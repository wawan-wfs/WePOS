package com.wepos.wepos_mobile

import android.Manifest
import android.bluetooth.BluetoothAdapter
import android.bluetooth.BluetoothDevice
import android.bluetooth.BluetoothSocket
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.app.ActivityCompat
import androidx.core.content.ContextCompat
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel
import java.io.IOException
import java.io.OutputStream
import java.util.UUID

class MainActivity : FlutterActivity() {
    private val CHANNEL = "wepos/printer"
    private val SPP_UUID: UUID = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB")
    
    private var bluetoothAdapter: BluetoothAdapter? = null
    private var bluetoothSocket: BluetoothSocket? = null
    private var outputStream: OutputStream? = null
    private var connectedDevice: BluetoothDevice? = null

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        JournalKeyChannel.register(flutterEngine.dartExecutor.binaryMessenger)
        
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
                    disconnect(result)
                }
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

    private fun connect(address: String, result: MethodChannel.Result) {
        if (bluetoothAdapter == null) {
            result.error("BLUETOOTH_NOT_AVAILABLE", "Bluetooth is not available", null)
            return
        }

        if (!hasBluetoothPermissions()) {
            result.error("PERMISSION_DENIED", "Bluetooth permissions not granted", null)
            return
        }

        Thread {
            try {
                // Disconnect existing connection
                disconnect(null)

                val device = bluetoothAdapter!!.getRemoteDevice(address)
                bluetoothSocket = device.createRfcommSocketToServiceRecord(SPP_UUID)
                
                // Cancel discovery as it slows down connection
                bluetoothAdapter!!.cancelDiscovery()
                
                bluetoothSocket!!.connect()
                outputStream = bluetoothSocket!!.outputStream
                connectedDevice = device

                runOnUiThread {
                    result.success(true)
                }
            } catch (e: SecurityException) {
                runOnUiThread {
                    result.error("SECURITY_EXCEPTION", e.message, null)
                }
            } catch (e: IOException) {
                runOnUiThread {
                    result.error("CONNECTION_ERROR", "Failed to connect: ${e.message}", null)
                }
                try {
                    bluetoothSocket?.close()
                } catch (closeException: IOException) {
                    // Ignore
                }
            } catch (e: Exception) {
                runOnUiThread {
                    result.error("UNKNOWN_ERROR", e.message, null)
                }
            }
        }.start()
    }

    private fun disconnect(result: MethodChannel.Result?) {
        try {
            outputStream?.close()
            bluetoothSocket?.close()
            outputStream = null
            bluetoothSocket = null
            connectedDevice = null
            result?.success(true)
        } catch (e: IOException) {
            result?.error("DISCONNECT_ERROR", e.message, null)
        }
    }

    private fun printReceipt(content: String, result: MethodChannel.Result) {
        if (outputStream == null || bluetoothSocket?.isConnected != true) {
            result.error("NOT_CONNECTED", "Printer is not connected", null)
            return
        }

        Thread {
            try {
                // Build ESC/POS commands
                val bytes = buildEscPosBytes(content)
                outputStream!!.write(bytes)
                outputStream!!.flush()

                runOnUiThread {
                    result.success(true)
                }
            } catch (e: IOException) {
                runOnUiThread {
                    result.error("PRINT_ERROR", "Failed to print: ${e.message}", null)
                }
            }
        }.start()
    }

    private fun printBytes(bytes: ByteArray, result: MethodChannel.Result) {
        if (outputStream == null || bluetoothSocket?.isConnected != true) {
            result.error("NOT_CONNECTED", "Printer is not connected", null)
            return
        }

        Thread {
            try {
                outputStream!!.write(bytes)
                outputStream!!.flush()

                runOnUiThread {
                    result.success(true)
                }
            } catch (e: IOException) {
                runOnUiThread {
                    result.error("PRINT_ERROR", "Failed to print: ${e.message}", null)
                }
            }
        }.start()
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

    override fun onDestroy() {
        disconnect(null)
        super.onDestroy()
    }
}
