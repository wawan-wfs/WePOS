import 'dart:async';
import 'dart:convert';
import 'dart:math';

/// Local state of a checkout submission. The key is created before the first
/// request and survives app restarts so a retry can never sell the cart twice.
enum OutboxStatus { pending, sending, confirmed, needsAttention }

class OutboxEntry {
  final int localId;
  final String idempotencyKey;
  final String origin;
  final String fingerprint;
  final Map<String, dynamic> payload;
  final List<Map<String, dynamic>>? displayItems;
  final List<Map<String, dynamic>>? receiptItems;
  final OutboxStatus status;
  final int attempts;
  final int serverAttempts;
  final String? lastError;
  final int? orderId;
  final String? orderNumber;
  final double? total;
  final double? change;
  final DateTime createdAt;
  final DateTime updatedAt;

  OutboxEntry({
    required this.localId,
    required this.idempotencyKey,
    required this.origin,
    required this.fingerprint,
    required this.payload,
    this.displayItems,
    this.receiptItems,
    required this.status,
    this.attempts = 0,
    this.serverAttempts = 0,
    this.lastError,
    this.orderId,
    this.orderNumber,
    this.total,
    this.change,
    required this.createdAt,
    required this.updatedAt,
  });

  bool get isOpen =>
      status == OutboxStatus.pending || status == OutboxStatus.sending;

  bool get isConfirmed => status == OutboxStatus.confirmed;

  OutboxEntry copyWith({
    OutboxStatus? status,
    int? attempts,
    int? serverAttempts,
    String? lastError,
    bool clearError = false,
    int? orderId,
    String? orderNumber,
    double? total,
    double? change,
    List<Map<String, dynamic>>? receiptItems,
    DateTime? updatedAt,
  }) {
    return OutboxEntry(
      localId: localId,
      idempotencyKey: idempotencyKey,
      origin: origin,
      fingerprint: fingerprint,
      payload: payload,
      displayItems: displayItems,
      receiptItems: receiptItems ?? this.receiptItems,
      status: status ?? this.status,
      attempts: attempts ?? this.attempts,
      serverAttempts: serverAttempts ?? this.serverAttempts,
      lastError: clearError ? null : (lastError ?? this.lastError),
      orderId: orderId ?? this.orderId,
      orderNumber: orderNumber ?? this.orderNumber,
      total: total ?? this.total,
      change: change ?? this.change,
      createdAt: createdAt,
      updatedAt: updatedAt ?? this.updatedAt,
    );
  }

  Map<String, dynamic> toJson() => {
    'local_id': localId,
    'idempotency_key': idempotencyKey,
    'origin': origin,
    'fingerprint': fingerprint,
    'payload': payload,
    if (displayItems != null) 'display_items': displayItems,
    if (receiptItems != null) 'receipt_items': receiptItems,
    'status': status.name,
    'attempts': attempts,
    'server_attempts': serverAttempts,
    'last_error': lastError,
    'order_id': orderId,
    'order_number': orderNumber,
    'total': total,
    'change': change,
    'created_at': createdAt.toIso8601String(),
    'updated_at': updatedAt.toIso8601String(),
  };

  factory OutboxEntry.fromJson(Map<String, dynamic> json) {
    List<Map<String, dynamic>>? parseItemList(dynamic raw) {
      if (raw is! List) return null;
      return raw
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList();
    }

    return OutboxEntry(
      localId: (json['local_id'] as num).toInt(),
      idempotencyKey: json['idempotency_key'] as String,
      origin: json['origin'] as String,
      fingerprint: json['fingerprint'] as String? ?? '',
      payload: Map<String, dynamic>.from(json['payload'] as Map),
      displayItems: parseItemList(json['display_items']),
      receiptItems: parseItemList(json['receipt_items']),
      status: OutboxStatus.values.firstWhere(
        (value) => value.name == json['status'],
        orElse: () => OutboxStatus.pending,
      ),
      attempts: (json['attempts'] as num?)?.toInt() ?? 0,
      serverAttempts: (json['server_attempts'] as num?)?.toInt() ?? 0,
      lastError: json['last_error'] as String?,
      orderId: (json['order_id'] as num?)?.toInt(),
      orderNumber: json['order_number'] as String?,
      total: (json['total'] as num?)?.toDouble(),
      change: (json['change'] as num?)?.toDouble(),
      createdAt: DateTime.parse(json['created_at'] as String),
      updatedAt: DateTime.parse(json['updated_at'] as String),
    );
  }
}

class SendOutcome {
  final int? statusCode;
  final Map<String, dynamic>? body;
  final String? networkError;

  const SendOutcome.response(this.statusCode, this.body) : networkError = null;

  const SendOutcome.network(this.networkError)
    : statusCode = null,
      body = null;
}

class SyncReport {
  final int sent;
  final int pending;
  final int needsAttention;
  final bool authRequired;
  final bool offline;

  const SyncReport({
    this.sent = 0,
    this.pending = 0,
    this.needsAttention = 0,
    this.authRequired = false,
    this.offline = false,
  });
}

abstract class OutboxStore {
  Future<String?> read();
  Future<void> write(String value);
}

class MemoryOutboxStore implements OutboxStore {
  String? value;

  @override
  Future<String?> read() async => value;

  @override
  Future<void> write(String value) async {
    this.value = value;
  }
}

typedef OutboxSender = Future<SendOutcome> Function(OutboxEntry entry);

/// Durable, single-flight checkout queue.
///
/// Rules the app must never break:
/// - a confirmed entry has a server order id and number;
/// - an entry from another account/store is never sent as the current one;
/// - a network error leaves the entry pending with its original key.
class CheckoutOutbox {
  CheckoutOutbox({
    required this.store,
    required this.sender,
    DateTime Function()? clock,
    String Function()? keyFactory,
    this.maxAttempts = 10,
    this.confirmedRetention = const Duration(hours: 24),
  }) : _clock = clock ?? DateTime.now,
       _keyFactory = keyFactory ?? _randomKey;

  final OutboxStore store;
  final OutboxSender sender;
  final DateTime Function() _clock;
  final String Function() _keyFactory;
  final int maxAttempts;

  /// Confirmed receipts older than this are dropped from the device on sync;
  /// the server keeps the authoritative record.
  final Duration confirmedRetention;

  bool _syncing = false;
  Future<void> _storageChain = Future<void>.value();

  bool get isSyncing => _syncing;

  Future<T> _serialized<T>(Future<T> Function() action) {
    final completer = Completer<T>();
    _storageChain = _storageChain.then((_) async {
      try {
        completer.complete(await action());
      } catch (error, stack) {
        completer.completeError(error, stack);
      }
    });
    return completer.future;
  }

  static String _randomKey() {
    final random = Random.secure();
    final bytes = List<int>.generate(16, (_) => random.nextInt(256));
    return 'm-${bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join()}';
  }

  Future<List<OutboxEntry>> entries() async {
    final raw = await store.read();
    if (raw == null || raw.isEmpty) return [];
    try {
      final decoded = jsonDecode(raw);
      if (decoded is! List) return [];
      return decoded
          .whereType<Map>()
          .map((item) => OutboxEntry.fromJson(Map<String, dynamic>.from(item)))
          .toList()
        ..sort((a, b) => a.localId.compareTo(b.localId));
    } catch (_) {
      return [];
    }
  }

  Future<OutboxEntry> enqueue({
    required Map<String, dynamic> payload,
    required String origin,
    List<Map<String, dynamic>>? displayItems,
  }) {
    return _serialized(() async {
      final list = await entries();
      final nextId = list.isEmpty
          ? 1
          : list.map((entry) => entry.localId).reduce(max) + 1;
      final now = _clock();
      final entry = OutboxEntry(
        localId: nextId,
        idempotencyKey: _keyFactory(),
        origin: origin,
        fingerprint: canonicalPayload(payload),
        payload: payload,
        displayItems: displayItems,
        status: OutboxStatus.pending,
        createdAt: now,
        updatedAt: now,
      );
      list.add(entry);
      await _save(list);
      return entry;
    });
  }

  Future<SyncReport> sync({required String currentOrigin}) async {
    if (_syncing) {
      final list = await entries();
      return SyncReport(
        pending: list.where((e) => e.isOpen).length,
        needsAttention: list
            .where((e) => e.status == OutboxStatus.needsAttention)
            .length,
      );
    }
    _syncing = true;
    try {
      final candidateIds = await _serialized(() async {
        var list = await entries();
        final cutoff = _clock().subtract(confirmedRetention);
        final kept = list.length;
        list = list
            .where(
              (entry) =>
                  !(entry.isConfirmed && entry.updatedAt.isBefore(cutoff)),
            )
            .toList();
        if (list.length != kept) await _save(list);
        return list
            .where((entry) => entry.isOpen)
            .map((entry) => entry.localId)
            .toList();
      });

      var sent = 0;
      var authRequired = false;
      var offline = false;

      for (final localId in candidateIds) {
        final prepared = await _serialized<OutboxEntry?>(() async {
          final list = await entries();
          final index = list.indexWhere((e) => e.localId == localId);
          if (index == -1) return null;
          final entry = list[index];
          if (!entry.isOpen) return null;

          if (entry.origin != currentOrigin) {
            list[index] = entry.copyWith(
              status: OutboxStatus.needsAttention,
              lastError: 'Antrean milik akun atau toko lain.',
              updatedAt: _clock(),
            );
            await _save(list);
            return null;
          }

          if (entry.serverAttempts >= maxAttempts) {
            list[index] = entry.copyWith(
              status: OutboxStatus.needsAttention,
              lastError: 'Terlalu sering gagal. Periksa lalu kirim ulang manual.',
              updatedAt: _clock(),
            );
            await _save(list);
            return null;
          }

          final sendingEntry = entry.copyWith(
            status: OutboxStatus.sending,
            attempts: entry.attempts + 1,
            clearError: true,
            updatedAt: _clock(),
          );
          list[index] = sendingEntry;
          await _save(list);
          return sendingEntry;
        });

        if (prepared == null) continue;

        SendOutcome outcome;
        try {
          outcome = await sender(prepared);
        } catch (error) {
          outcome = SendOutcome.network(error.toString());
        }

        final shouldStop = await _serialized<bool>(() async {
          final list = await entries();
          final index = list.indexWhere((e) => e.localId == localId);
          if (index == -1) return false;
          final latest = list[index];

          if (outcome.networkError != null || outcome.statusCode == null) {
            list[index] = latest.copyWith(
              status: OutboxStatus.pending,
              lastError: 'Menunggu koneksi. Akan dicoba lagi.',
              updatedAt: _clock(),
            );
            await _save(list);
            offline = true;
            return true;
          }

          final code = outcome.statusCode!;
          final body = outcome.body;

          if (code == 200 || code == 201) {
            final data = body?['data'];
            final id = data is Map ? data['id'] : null;
            final number = data is Map ? data['order_number'] : null;

            if (id is! num || number is! String || number.isEmpty) {
              list[index] = latest.copyWith(
                status: OutboxStatus.pending,
                serverAttempts: latest.serverAttempts + 1,
                lastError:
                    'Respons server tidak lengkap. Menunggu percobaan ulang.',
                updatedAt: _clock(),
              );
              await _save(list);
              offline = true;
              return true;
            }

            final rawItems = data['items'];
            final receiptItems = rawItems is List
                ? rawItems
                      .whereType<Map>()
                      .map((item) => Map<String, dynamic>.from(item))
                      .toList()
                : null;

            list[index] = latest.copyWith(
              status: OutboxStatus.confirmed,
              orderId: id.toInt(),
              orderNumber: number,
              total: (data['total'] as num?)?.toDouble(),
              change: (data['change_amount'] as num?)?.toDouble(),
              receiptItems: receiptItems,
              clearError: true,
              updatedAt: _clock(),
            );
            await _save(list);
            sent++;
            return false;
          }

          if (code == 401) {
            list[index] = latest.copyWith(
              status: OutboxStatus.pending,
              lastError: 'Sesi berakhir. Masuk lagi untuk mengirim.',
              updatedAt: _clock(),
            );
            await _save(list);
            authRequired = true;
            return true;
          }

          if (code == 408 || code == 429 || code >= 500) {
            list[index] = latest.copyWith(
              status: OutboxStatus.pending,
              serverAttempts: latest.serverAttempts + 1,
              lastError: 'Server sedang sibuk. Akan dicoba lagi.',
              updatedAt: _clock(),
            );
            await _save(list);
            return true;
          }

          final errorCode = body?['code'];
          if (code == 409 && errorCode == 'checkout_in_progress') {
            list[index] = latest.copyWith(
              status: OutboxStatus.pending,
              lastError: 'Checkout masih diproses server. Akan dicoba lagi.',
              updatedAt: _clock(),
            );
            await _save(list);
            return true;
          }

          if (code == 409 && errorCode == 'checkout_retry') {
            list[index] = latest.copyWith(
              status: OutboxStatus.pending,
              clearError: true,
              updatedAt: _clock(),
            );
            await _save(list);
            return false;
          }

          list[index] = latest.copyWith(
            status: OutboxStatus.needsAttention,
            serverAttempts: latest.serverAttempts + 1,
            lastError: _message(body) ?? 'Checkout ditolak server ($code).',
            updatedAt: _clock(),
          );
          await _save(list);
          return false;
        });

        if (shouldStop) break;
      }

      final finalList = await _serialized(entries);
      return SyncReport(
        sent: sent,
        pending: finalList
            .where((e) => e.status == OutboxStatus.pending || e.status == OutboxStatus.sending)
            .length,
        needsAttention: finalList
            .where((e) => e.status == OutboxStatus.needsAttention)
            .length,
        authRequired: authRequired,
        offline: offline,
      );
    } finally {
      _syncing = false;
    }
  }

  Future<void> retry(int localId) {
    return _serialized(() async {
      final list = await entries();
      final index = list.indexWhere((entry) => entry.localId == localId);
      if (index == -1 || list[index].isConfirmed) return;
      list[index] = list[index].copyWith(
        status: OutboxStatus.pending,
        attempts: 0,
        serverAttempts: 0,
        clearError: true,
        updatedAt: _clock(),
      );
      await _save(list);
    });
  }

  Future<void> discard(int localId) {
    return _serialized(() async {
      final list = await entries();
      list.removeWhere((entry) => entry.localId == localId);
      await _save(list);
    });
  }

  Future<void> _save(List<OutboxEntry> list) async {
    await store.write(jsonEncode(list.map((entry) => entry.toJson()).toList()));
  }

  static String? _message(Map<String, dynamic>? body) {
    final message = body?['message'];
    return message is String && message.isNotEmpty ? message : null;
  }
}

/// Stable representation of a cart for audit; the server hashes its own view.
String canonicalPayload(Map<String, dynamic> payload) {
  Object? normalize(Object? value) {
    if (value is Map) {
      final keys = value.keys.map((key) => key.toString()).toList()..sort();
      return {for (final key in keys) key: normalize(value[key])};
    }
    if (value is List) return value.map(normalize).toList();
    return value;
  }

  return jsonEncode(normalize(payload));
}
