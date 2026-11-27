import Flutter
import UIKit
import CryptoKit
import Security

@main
@objc class AppDelegate: FlutterAppDelegate {
  private var archiveBridge: ArchiveDocumentBridge?
  override func application(
    _ application: UIApplication,
    didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
  ) -> Bool {
    GeneratedPluginRegistrant.register(with: self)
    if let controller = window?.rootViewController as? FlutterViewController {
      archiveBridge = ArchiveDocumentBridge(controller: controller)
      let channel = FlutterMethodChannel(name: "wepos/financial-journal", binaryMessenger: controller.binaryMessenger)
      channel.setMethodCallHandler { call, result in
        JournalKeyBridge.handle(call, result: result)
      }
    }
    return super.application(application, didFinishLaunchingWithOptions: launchOptions)
  }
}

private enum JournalKeyBridge {
  static let queue = DispatchQueue(label: "wepos.financial.journal")
  static let service = "wepos.financial.journal.aes.v1"
  enum Failure: Error { case unavailable }
  static func key(create: Bool) throws -> SymmetricKey {
    let query: [String: Any] = [kSecClass as String:kSecClassGenericPassword,
      kSecAttrService as String:service, kSecAttrAccount as String:"key",
      kSecReturnData as String:true, kSecMatchLimit as String:kSecMatchLimitOne]
    var item: CFTypeRef?
    let status = SecItemCopyMatching(query as CFDictionary, &item)
    if status == errSecSuccess, let data = item as? Data, data.count == 32 { return SymmetricKey(data: data) }
    guard status == errSecItemNotFound && create else { throw Failure.unavailable }
    let key = SymmetricKey(size: .bits256)
    let data = key.withUnsafeBytes { Data($0) }
    let attrs: [String: Any] = [kSecClass as String:kSecClassGenericPassword,
      kSecAttrService as String:service, kSecAttrAccount as String:"key",
      kSecAttrAccessible as String:kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly, kSecValueData as String:data]
    guard SecItemAdd(attrs as CFDictionary,nil) == errSecSuccess else { throw Failure.unavailable }
    return key
  }
  static func handle(_ call: FlutterMethodCall, result: @escaping FlutterResult) {
    queue.async {
      do {
        let args = call.arguments as? [String: Any] ?? [:]
        if call.method == "ensure" {
          _ = try key(create: args["create"] as? Bool == true)
          DispatchQueue.main.async { result(true) }; return
        }
        if call.method == "portableSeal" || call.method == "portableOpen" {
          guard let raw = args["key"] as? FlutterStandardTypedData, raw.data.count == 32,
            let input = args["data"] as? FlutterStandardTypedData, !input.data.isEmpty,
            input.data.count <= (call.method == "portableSeal" ? 262144 : 262172) else { throw Failure.unavailable }
          let k = SymmetricKey(data: raw.data)
          let aad = Data("wepos-portable-pending-v1".utf8)
          let output: Data
          if call.method == "portableSeal" {
            let box = try AES.GCM.seal(input.data, using: k, authenticating: aad)
            guard let combined = box.combined else { throw Failure.unavailable }
            output = combined
          } else {
            guard input.data.count >= 29 else { throw Failure.unavailable }
            output = try AES.GCM.open(AES.GCM.SealedBox(combined: input.data), using: k, authenticating: aad)
          }
          DispatchQueue.main.async { result(FlutterStandardTypedData(bytes: output)) }; return
        }
        guard call.method == "seal" || call.method == "open" else {
          DispatchQueue.main.async { result(FlutterMethodNotImplemented) }; return
        }
        guard let a = args["aad"] as? FlutterStandardTypedData, let d = args["data"] as? FlutterStandardTypedData,
          !a.data.isEmpty, a.data.count <= 8192, !d.data.isEmpty,
          d.data.count <= (call.method == "seal" ? 262144 : 262172) else { throw Failure.unavailable }
        let k = try key(create: false)
        let output: Data
        if call.method == "seal" {
          let box = try AES.GCM.seal(d.data, using: k, authenticating: a.data)
          guard let combined = box.combined else { throw Failure.unavailable }
          output = combined
        } else {
          guard d.data.count >= 29 else { throw Failure.unavailable }
          output = try AES.GCM.open(AES.GCM.SealedBox(combined: d.data), using: k, authenticating: a.data)
        }
        DispatchQueue.main.async { result(FlutterStandardTypedData(bytes: output)) }
      } catch {
        DispatchQueue.main.async { result(FlutterError(code: "JOURNAL_CRYPTO", message: "Financial journal key or record unavailable", details: nil)) }
      }
    }
  }
}


/// Ciphertext-only native document transfer. All recovery authentication stays in Dart.
private final class ArchiveDocumentBridge: NSObject, UIDocumentPickerDelegate {
  private weak var controller: FlutterViewController?
  private let worker = DispatchQueue(label: "wepos.archive.document")
  private var pending: FlutterResult?
  private var exportFolder: URL?
  private var exporting = false
  private var streaming = false
  private let maxStreamBytes=64*1024*1024
  private let maxBytes = 16_500_000
  private let channel: FlutterMethodChannel
  init(controller: FlutterViewController) {
    self.controller = controller
    self.channel = FlutterMethodChannel(name: "wepos/archive-file", binaryMessenger: controller.binaryMessenger)
    super.init()
    channel.setMethodCallHandler { [weak self] call, result in
      guard let self = self else { result(FlutterError(code: "ARCHIVE_FILE", message: "Picker unavailable", details: nil)); return }
      self.handle(call, result)
    }
    // Delete only private temporary ciphertext left by a terminated export.
    worker.async {
      let dir = FileManager.default.temporaryDirectory
      if let urls = try? FileManager.default.contentsOfDirectory(at: dir, includingPropertiesForKeys: nil) {
        for url in urls where url.lastPathComponent.hasPrefix("wepos-archive-export-") {
          try? FileManager.default.removeItem(at: url)
        }
      }
    }
  }
  private func valid(_ data: Data) -> Bool {
    guard data.count <= maxBytes, data.count > 4,
          data.allSatisfy({ $0 >= 32 && $0 <= 126 }),
          let prefix = String(data: data.prefix(4), encoding: .ascii) else { return false }
    return ["WP1:", "WA1:", "WA2:"].contains(prefix)
  }
  private func handle(_ call: FlutterMethodCall, _ result: @escaping FlutterResult) {
    guard pending == nil, let controller = controller, controller.presentedViewController == nil else {
      result(FlutterError(code: "ARCHIVE_BUSY", message: "Picker unavailable or busy", details: nil)); return
    }
    if call.method == "open" || call.method == "openStream" {
      streaming = call.method == "openStream"
      pending = result; exporting = false
      let picker = UIDocumentPickerViewController(documentTypes: ["public.data"], in: .import)
      picker.delegate = self; picker.allowsMultipleSelection = false
      controller.present(picker, animated: true); return
    }
    if call.method == "saveStream" {
      guard let args=call.arguments as? [String:Any],let path=args["path"] as? String,
        let cache=FileManager.default.urls(for:.cachesDirectory,in:.userDomainMask).first else { result(failure());return }
      let url=URL(fileURLWithPath:path).resolvingSymlinksInPath()
      guard url.deletingLastPathComponent().path==cache.resolvingSymlinksInPath().path,
        url.lastPathComponent.range(of:"^wepos-wa3-[A-Za-z0-9-]+\\.wa3$",options:.regularExpression) != nil,
        let size=(try? url.resourceValues(forKeys:[.fileSizeKey]))?.fileSize,size>4,size<=maxStreamBytes,
        let handle=try? FileHandle(forReadingFrom:url) else { result(failure());return }
      let prefix=handle.readData(ofLength:4);handle.closeFile()
      guard prefix==Data("WA3:".utf8) else { result(failure());return }
      pending=result;exporting=true;streaming=true
      let picker=UIDocumentPickerViewController(url:url,in:.exportToService)
      picker.delegate=self;controller.present(picker,animated:true);return
    }
    guard call.method == "save" else { result(FlutterMethodNotImplemented); return }
    guard let args = call.arguments as? [String: Any], let bundle = args["bundle"] as? String,
          bundle.utf8.count <= maxBytes, let data = bundle.data(using: .ascii), valid(data) else {
      result(FlutterError(code: "ARCHIVE_FILE", message: "Invalid ciphertext", details: nil)); return
    }
    pending = result; exporting = true
    worker.async {
      let folder = FileManager.default.temporaryDirectory.appendingPathComponent("wepos-archive-export-" + UUID().uuidString, isDirectory: true)
      let file = folder.appendingPathComponent("wepos-recovery.wa2")
      do {
        try FileManager.default.createDirectory(at: folder, withIntermediateDirectories: false)
        try data.write(to: file, options: [.atomic, .completeFileProtection])
        DispatchQueue.main.async {
          guard let c = self.controller, c.presentedViewController == nil else {
            try? FileManager.default.removeItem(at: folder); self.finish(self.failure()); return
          }
          self.exportFolder = folder
          let picker = UIDocumentPickerViewController(url: file, in: .exportToService)
          picker.delegate = self; c.present(picker, animated: true)
        }
      } catch {
        try? FileManager.default.removeItem(at: folder)
        DispatchQueue.main.async { self.finish(self.failure()) }
      }
    }
  }
  private func failure() -> FlutterError {
    return FlutterError(code: "ARCHIVE_FILE", message: "Document not completely processed", details: nil)
  }
  private func finish(_ value: Any?) {
    let result = pending; pending = nil
    if let folder = exportFolder { try? FileManager.default.removeItem(at: folder) }
    exportFolder = nil; exporting = false; streaming=false; result?(value)
  }
  func documentPickerWasCancelled(_ controller: UIDocumentPickerViewController) { finish(nil) }
  func documentPicker(_ controller: UIDocumentPickerViewController, didPickDocumentsAt urls: [URL]) {
    guard pending != nil, urls.count == 1, let url = urls.first else { finish(failure()); return }
    if exporting { finish(true); return }
    let useStream=streaming
    worker.async {
      let scoped = url.startAccessingSecurityScopedResource()
      defer { if scoped { url.stopAccessingSecurityScopedResource() } }
      do {
        let handle = try FileHandle(forReadingFrom: url); defer { handle.closeFile() }
        if useStream {
          guard let cache=FileManager.default.urls(for:.cachesDirectory,in:.userDomainMask).first else { throw JournalKeyBridge.Failure.unavailable }
          let file=cache.appendingPathComponent("wepos-wa3-"+UUID().uuidString+".wa3")
          do {
            let prefix=handle.readData(ofLength:4)
            guard prefix==Data("WA3:".utf8) else { throw JournalKeyBridge.Failure.unavailable }
            try prefix.write(to:file,options:[.atomic,.completeFileProtection])
            let output=try FileHandle(forWritingTo:file);defer { output.closeFile() };output.seekToEndOfFile()
            var total=4
            while true {
              let chunk=handle.readData(ofLength:65536);if chunk.isEmpty { break }
              guard chunk.count<=self.maxStreamBytes-total else { throw JournalKeyBridge.Failure.unavailable }
              output.write(chunk);total+=chunk.count
            }
            output.synchronizeFile()
            DispatchQueue.main.async { self.finish(file.path) };return
          }catch{try? FileManager.default.removeItem(at:file);throw error}
        }
        var data = Data()
        while true {
          let next = handle.readData(ofLength: 65_536)
          if next.isEmpty { break }
          guard next.count <= self.maxBytes - data.count else { throw JournalKeyBridge.Failure.unavailable }
          data.append(next)
        }
        guard self.valid(data), let text = String(data: data, encoding: .ascii) else { throw JournalKeyBridge.Failure.unavailable }
        DispatchQueue.main.async { self.finish(text) }
      } catch { DispatchQueue.main.async { self.finish(self.failure()) } }
    }
  }
}
