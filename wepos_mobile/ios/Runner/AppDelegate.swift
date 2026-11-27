import Flutter
import UIKit
import CryptoKit
import Security

@main
@objc class AppDelegate: FlutterAppDelegate {
  override func application(
    _ application: UIApplication,
    didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
  ) -> Bool {
    GeneratedPluginRegistrant.register(with: self)
    if let controller = window?.rootViewController as? FlutterViewController {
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
