package com.wepos.wepos_mobile

import android.Manifest
import android.bluetooth.BluetoothAdapter
import android.bluetooth.BluetoothDevice
import android.bluetooth.BluetoothSocket
import android.content.pm.PackageManager
import android.content.Intent
import java.security.MessageDigest
import java.util.concurrent.ConcurrentHashMap
import android.os.Build
import androidx.core.app.ActivityCompat
import androidx.core.content.ContextCompat
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import java.io.IOException
import java.io.OutputStream
import java.util.UUID
import java.util.concurrent.ArrayBlockingQueue
import java.util.concurrent.ThreadPoolExecutor
import java.util.concurrent.Executors
import java.util.concurrent.TimeUnit
import java.util.concurrent.RejectedExecutionException
import java.util.concurrent.atomic.AtomicBoolean

class MainActivity : FlutterActivity() {
    private val CHANNEL = "wepos/printer"
    private val SPP_UUID: UUID = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB")
    
    private var bluetoothAdapter: BluetoothAdapter? = null
    @Volatile private var bluetoothSocket: BluetoothSocket? = null
    @Volatile private var outputStream: OutputStream? = null
    @Volatile private var connectedDevice: BluetoothDevice? = null
    @Volatile private var printerStatus = "disconnected"
    private val printerQueue = ThreadPoolExecutor(1, 1, 0L, TimeUnit.MILLISECONDS, ArrayBlockingQueue(4))
    private val watchdog = Executors.newSingleThreadScheduledExecutor()
    private val activePrints = ConcurrentHashMap.newKeySet<String>()
    private val printJournal by lazy { PrintAttemptJournal(applicationContext) }
    private val archiveFiles by lazy { ArchiveFileBridge(this) }

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        JournalKeyChannel.register(flutterEngine.dartExecutor.binaryMessenger)
        archiveFiles.register(flutterEngine.dartExecutor.binaryMessenger)
        
        bluetoothAdapter = BluetoothAdapter.getDefaultAdapter()
        
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, CHANNEL).setMethodCallHandler { call, result ->
            when (call.method) {
                "sdkInt" -> result.success(Build.VERSION.SDK_INT)
                "scanDevices" -> {
                    scanDevices(result)
                }
                "connect" -> {
                    val address = call.argument<String>("address")
                    if (address != null) {
                        connect(address, result)
                    } else {
                        result.error("INVALID_ARGUMENT", "Address is required", null)
                    }
                }
                "disconnect" -> {
                    submitPrinter(result, "disconnect") { closePrinter(); true }
                }
                "printJournalStatus" -> try { result.success(printJournal.status()) } catch (_: Exception) { result.error("PRINT_JOURNAL", "Jurnal printer tidak tersedia", null) }
                "printJournalHistory" -> try {
                    val before=call.argument<Number>("before")?.toLong()
                    val limit=call.argument<Number>("limit")?.toInt() ?: 30
                    result.success(printJournal.history(before,limit))
                } catch (_: Exception) { result.error("PRINT_JOURNAL","Histori printer tidak tersedia",null) }
                "ackPrintAttempt" -> {
                    val id = call.argument<String>("id")
                    if (id == null || activePrints.isNotEmpty()) result.error("PRINT_JOURNAL", "Masih ada proses cetak aktif", null)
                    else submitPrinter(result, "ack") { _ -> printJournal.acknowledge(id); true }
                }
                "transportStatus" -> result.success(mapOf("state" to printerStatus, "queued" to printerQueue.queue.size, "connected" to (bluetoothSocket?.isConnected == true), "physicalPrintVerified" to false))
                "isConnected" -> {
                    result.success(bluetoothSocket?.isConnected ?: false)
                }
                "print" -> {
                    val content = call.argument<String>("content")
                    if (content != null) {
                        printReceipt(content, result)
                    } else {
                        result.error("INVALID_ARGUMENT", "Content is required", null)
                    }
                }
                "printBytes" -> {
                    val bytes = call.argument<ByteArray>("bytes")
                    if (bytes != null) {
                        printBytes(bytes, result)
                    } else {
                        result.error("INVALID_ARGUMENT", "Bytes are required", null)
                    }
                }
                else -> {
                    result.notImplemented()
                }
            }
        }
    }

    private fun hasBluetoothPermissions(): Boolean {
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            ContextCompat.checkSelfPermission(this, Manifest.permission.BLUETOOTH_CONNECT) == PackageManager.PERMISSION_GRANTED &&
            ContextCompat.checkSelfPermission(this, Manifest.permission.BLUETOOTH_SCAN) == PackageManager.PERMISSION_GRANTED
        } else {
            ContextCompat.checkSelfPermission(this, Manifest.permission.BLUETOOTH) == PackageManager.PERMISSION_GRANTED &&
            ContextCompat.checkSelfPermission(this, Manifest.permission.BLUETOOTH_ADMIN) == PackageManager.PERMISSION_GRANTED
        }
    }

    private fun scanDevices(result: MethodChannel.Result) {
        if (bluetoothAdapter == null) {
            result.error("BLUETOOTH_NOT_AVAILABLE", "Bluetooth is not available on this device", null)
            return
        }

        if (!hasBluetoothPermissions()) {
            result.error("PERMISSION_DENIED", "Bluetooth permissions not granted", null)
            return
        }

        try {
            val pairedDevices: Set<BluetoothDevice> = bluetoothAdapter!!.bondedDevices
            val deviceList = mutableListOf<Map<String, Any>>()

            for (device in pairedDevices) {
                deviceList.add(mapOf(
                    "name" to (device.name ?: "Unknown Device"),
                    "address" to device.address,
                    "type" to getDeviceType(device)
                ))
            }

            result.success(deviceList)
        } catch (e: SecurityException) {
            result.error("SECURITY_EXCEPTION", e.message, null)
        } catch (e: Exception) {
            result.error("SCAN_ERROR", e.message, null)
        }
    }

    private fun getDeviceType(device: BluetoothDevice): String {
        return try {
            when (device.bluetoothClass?.majorDeviceClass) {
                0x0600 -> "imaging" // Printers are in imaging class
                else -> "unknown"
            }
        } catch (e: SecurityException) {
            "unknown"
        }
    }

    /** Serialize transport writes; any timeout is uncertain, never auto-resend. */
    private fun submitPrinter(result: MethodChannel.Result, operation: String, done: () -> Unit = {}, task: (AtomicBoolean) -> Boolean) {
        try {
            printerQueue.execute {
                val completed = AtomicBoolean(false)
                val timeout = try {
                    watchdog.schedule({
                        if (completed.compareAndSet(false, true)) {
                            val timedOutSocket = bluetoothSocket
                            printerStatus = "uncertain"
                            try { timedOutSocket?.close() } catch (_: Exception) {}
                            runOnUiThread { result.error("TRANSPORT_TIMEOUT", "Hasil transport tidak pasti. Periksa printer sebelum mengulang.", null) }
                        }
                    }, 15, TimeUnit.SECONDS)
                } catch (_: RejectedExecutionException) {
                    runOnUiThread { result.error("PRINTER_CLOSED", "Printer transport closed", null) }
                    done(); return@execute
                }
                try {
                    val sent = task(completed)
                    if (completed.compareAndSet(false, true)) {
                        printerStatus = when (operation) {
                            "print" -> "sent_unverified"
                            "connect" -> "connected"
                            "ack" -> printerStatus
                            else -> "disconnected"
                        }
                        runOnUiThread { result.success(sent) }
                    } else {
                        closePrinter()
                        printerStatus = "uncertain"
                    }
                } catch (_: Exception) {
                    closePrinter()
                    if (completed.compareAndSet(false, true)) {
                        printerStatus = if (operation == "print") "uncertain" else "disconnected"
                        runOnUiThread { result.error("TRANSPORT_ERROR", "Operasi printer gagal atau belum terkonfirmasi. Tidak ada retry otomatis.", null) }
                    }
                } finally {
                    timeout.cancel(false); done()
                }
            }
        } catch (_: RejectedExecutionException) {
            done(); result.error("PRINTER_BUSY", "Antrean printer penuh atau telah ditutup", null)
        }
    }

    private fun connect(address: String, result: MethodChannel.Result) {
        if (bluetoothAdapter == null || !hasBluetoothPermissions() || !BluetoothAdapter.checkBluetoothAddress(address)) {
            result.error("PRINTER_UNAVAILABLE", "Bluetooth, izin atau alamat tidak valid", null); return
        }
        submitPrinter(result, "connect") { completed ->
            if (completed.get()) throw IOException("Connection timed out")
            closePrinter()
            val adapter = bluetoothAdapter ?: throw IOException("Bluetooth unavailable")
            val device = adapter.getRemoteDevice(address)
            if (device.bondState != BluetoothDevice.BOND_BONDED) throw IOException("Device not paired")
            val socket = device.createRfcommSocketToServiceRecord(SPP_UUID)
            bluetoothSocket = socket
            if (completed.get()) { socket.close(); throw IOException("Connection timed out") }
            adapter.cancelDiscovery()
            socket.connect()
            outputStream = socket.outputStream
            connectedDevice = device
            true
        }
    }

    private fun closePrinter() {
        val stream = outputStream
        val socket = bluetoothSocket
        outputStream = null; bluetoothSocket = null; connectedDevice = null
        try { socket?.close() } catch (_: Exception) {}
        try { stream?.close() } catch (_: Exception) {}
    }

    private fun printReceipt(content: String, result: MethodChannel.Result) {
        if (content.length > 16000) {
            result.error("INVALID_ARGUMENT", "Receipt too large", null); return
        }
        // Plain receipt text cannot inject raw printer control sequences.
        val safe = content.replace(Regex("[\\x00-\\x08\\x0B-\\x1F\\x7F]"), " ")
        printBytes(buildEscPosBytes(safe), result)
    }

    private fun printBytes(bytes: ByteArray, result: MethodChannel.Result) {
        if (bytes.isEmpty() || bytes.size > 65536) {
            result.error("INVALID_ARGUMENT", "Invalid printer payload", null); return
        }
        if (!hasBluetoothPermissions()) {
            result.error("PERMISSION_DENIED", "Bluetooth permissions not granted", null); return
        }
        val payload = bytes.copyOf()
        val fingerprint = MessageDigest.getInstance("SHA-256").digest(payload).joinToString("") { "%02x".format(it.toInt() and 0xff) }
        if (!activePrints.add(fingerprint)) { result.error("PRINT_DUPLICATE_PENDING", "Salinan yang sama masih diproses. Periksa hasil sebelum mencetak ulang.", null); return }
        submitPrinter(result, "print", { activePrints.remove(fingerprint) }) { completed ->
            if (completed.get()) throw IOException("Print timed out")
            val stream = outputStream ?: throw IOException("Printer not connected")
            if (bluetoothSocket?.isConnected != true) throw IOException("Printer not connected")
            val attempt = printJournal.begin(fingerprint)
            var sent = false
            try {
                if (completed.get()) throw IOException("Print timed out")
                stream.write(payload)
                stream.flush()
                sent = !completed.get()
                if (!sent) throw IOException("Print uncertain")
                true
            } finally {
                printJournal.finish(attempt, sent && !completed.get())
            }
        }
    }

    private fun buildEscPosBytes(text: String): ByteArray {
        val bytes = mutableListOf<Byte>()
        
        // Initialize printer
        bytes.addAll(listOf(0x1B, 0x40).map { it.toByte() }) // ESC @ - Initialize
        
        // Set character set
        bytes.addAll(listOf(0x1B, 0x74, 0x00).map { it.toByte() }) // Code page
        
        // Add text content as bytes
        bytes.addAll(text.toByteArray(Charsets.UTF_8).toList())
        
        // Feed and cut
        bytes.addAll(listOf(0x0A, 0x0A, 0x0A, 0x0A).map { it.toByte() }) // Line feeds
        bytes.addAll(listOf(0x1D, 0x56, 0x00).map { it.toByte() }) // GS V 0 - Cut
        
        return bytes.toByteArray()
    }

    @Deprecated("Activity result bridge")
    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        if (!archiveFiles.onResult(requestCode, resultCode, data)) super.onActivityResult(requestCode, resultCode, data)
    }

    override fun onDestroy() {
        archiveFiles.close()
        activePrints.clear()
        printerQueue.shutdownNow()
        watchdog.shutdownNow()
        closePrinter()
        super.onDestroy()
    }
}
