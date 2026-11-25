import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../services/api_service.dart';
import '../../services/checkout_outbox.dart';
import '../../services/operation_journal.dart';

/// Explicitly opt-in pilot; production navigation stays read-only by default.
class CheckoutPilotScreen extends StatefulWidget {
  const CheckoutPilotScreen({super.key, required this.api, required this.scope});
  final ApiService api;
  final CheckoutScope scope;

  @override
  State<CheckoutPilotScreen> createState() => _CheckoutPilotScreenState();
}

class _CheckoutPilotScreenState extends State<CheckoutPilotScreen> {
  final _outbox = CheckoutOutbox.instance;
  final _cash = TextEditingController();
  final _discount = TextEditingController(text: '0');
  final _money = NumberFormat.currency(locale: 'id_ID', symbol: 'Rp ', decimalDigits: 0);
  final Map<int, int> _cart = {};
  final Map<int, String> _names = {};
  List<Map<String, dynamic>> _products = [];
  Map<String, dynamic>? _pending, _quote, _receipt, _shift;
  bool _busy = true, _enabled = false, _ready = false;
  int _page = 1, _last = 1;
  String? _message, _serverEpoch;
  Map<String, dynamic>? _currentOrder;
  late final int _epoch;

  @override
  void initState() {
    super.initState();
    _epoch = widget.api.sessionEpoch;
    _initialize();
  }

  @override
  void dispose() {
    _cash.dispose();
    _discount.dispose();
    super.dispose();
  }

  Future<Response> _request(String method, String path,
      {Map<String, dynamic>? data, Map<String, dynamic>? query}) =>
      widget.api.checkoutRequest(method, path,
          origin: widget.scope.origin, epoch: _epoch, data: data, queryParams: query);

  Future<void> _initialize() async {
    try {
      _pending = await _outbox.pending(widget.scope);
      _ready = true;
      await _refresh();
    } catch (_) {
      _message = 'Belum dapat memuat transaksi. Periksa koneksi dan penyimpanan.';
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _refresh() async {
    _quote = null;
    _enabled = false;
    _serverEpoch = null;
    final capability = await _request('GET', '/checkout/capabilities');
    final shift = await _request('GET', '/shift/current');
    final raw = shift.data['shift'];
    _shift = raw == null ? null : Map<String, dynamic>.from(raw as Map);
    await _loadProducts(1);
    _serverEpoch = capability.data['epoch'] as String?;
    _enabled = capability.data['checkout_enabled'] == true && _serverEpoch != null;
  }

  Future<void> _loadProducts(int page) async {
    final response = await _request('GET', '/products', query: {'page': page});
    final body = response.data as Map;
    _products = (body['data'] as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
    _page = body['meta']['current_page'] as int;
    _last = body['meta']['last_page'] as int;
  }

  Future<void> _run(Future<void> Function() action) async {
    if (_busy || !_ready) return;
    setState(() { _busy = true; _message = null; });
    try {
      await action();
    } on DioException catch (e) {
      final code = e.response?.statusCode ?? 'jaringan';
      _message = _pending != null
          ? 'Transaksi belum terkonfirmasi ($code). Jangan buat transaksi baru; periksa bukti atau ulangi kunci yang sama.'
          : 'Permintaan gagal ($code). Periksa koneksi, izin, stok, dan harga.';
    } catch (_) {
      _message = 'Operasi belum terkonfirmasi. Periksa sesi atau penyimpanan.';
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Map<String, dynamic> _cartData() => {
    'epoch': _serverEpoch,
    'shift_id': _shift!['id'],
    'items': _cart.entries.map((e) => {'product_id': e.key, 'quantity': e.value}).toList(),
    'discount_amount': int.tryParse(_discount.text) ?? -1,
  };

  Future<void> _price() => _run(() async {
    _quote = null;
    final response = await _request('POST', '/checkout/quote', data: _cartData());
    _quote = Map<String, dynamic>.from(response.data['quote'] as Map);
  });

  Future<void> _pay() => _run(() async {
    final total = _quote!['total'] as int;
    final cash = int.tryParse(_cash.text) ?? -1;
    if (cash < total || total <= 0) throw ArgumentError('Uang tunai kurang.');
    if(await OperationJournal.instance.pending(widget.scope)!=null)throw StateError('Selesaikan operasi tertunda.');
    _pending = await _outbox.enqueue(widget.scope,
      epoch: _serverEpoch!, shiftId: _shift!['id'] as int, quantities: Map.of(_cart),
      total: total, cash: cash, discount: int.parse(_discount.text));
    await _send();
  });

  Future<void> _send() async {
    final payload = _pending!;
    if (payload['epoch'] == null || payload['epoch'] != _serverEpoch) {
      throw StateError('Generasi transaksi berbeda. Hubungi supervisor.');
    }
    final result = await _request('POST', '/checkout', data: payload);
    await _accept(payload, result.data);
  }

  Future<void> _lookup() => _run(() async {
    final payload = _pending!;
    final result = await _request('GET', '/checkout/${payload['request_key']}');
    await _accept(payload, result.data);
  });

  Future<void> _abandon() async {
    final consent = await showDialog<bool>(context: context, builder: (context) =>
      AlertDialog(title: const Text('Tutup transaksi yang belum pasti?'),
        content: const Text('Server akan memeriksa kunci. Jika penjualan sudah tercatat, bukti tetap dikembalikan. Jika belum, kunci ditutup permanen. Jangan lakukan ini setelah pemulihan backup sebelum rekonsiliasi kas.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Kembali')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Periksa dan tutup kunci')),
        ]));
    if (!mounted || consent != true || _pending == null) return;
    await _run(() async {
      final payload = _pending!;
      final result = await _request('POST', '/checkout/'+payload['request_key'].toString()+'/abandon',
        data: {'confirm_no_sale': true, 'epoch': payload['epoch']});
      await _accept(payload, result.data);
    });
  }

  Future<void> _accept(Map<String, dynamic> payload, dynamic result) async {
    final body = result as Map;
    final receipt = Map<String, dynamic>.from(body['receipt'] as Map);
    final current = body['current_order'];
    await _outbox.confirm(widget.scope, payload, receipt);
    _receipt = receipt;
    _currentOrder = current is Map ? Map<String, dynamic>.from(current) : null;
    _pending = null;
    _quote = null;
    _cart.clear();
    if (mounted) _cash.clear();
    try { await _refresh(); } catch (_) {
      _enabled = false;
      _message = 'Hasil transaksi terkonfirmasi; katalog belum diperbarui.';
    }
  }

  void _change(Map<String, dynamic> product, int delta) {
    final id = product['id'] as int;
    final old = _cart[id] ?? 0;
    final next = old + delta;
    if (next < 0 || next > 999 || (delta > 0 && product['track_stock'] == true && next > (product['stock'] as int))) return;
    setState(() {
      _quote = null;
      _receipt = null;
      _currentOrder = null;
      _names[id] = product['name'] as String;
      if (next == 0) { _cart.remove(id); } else { _cart[id] = next; }
    });
  }

  @override
  Widget build(BuildContext context) {
    final sameEpoch = _pending != null && _serverEpoch != null && _pending!['epoch'] == _serverEpoch;
    final editable = _ready && !_busy && _enabled && _shift != null && _pending == null;
    return PopScope(canPop: !_busy, child: Scaffold(
      appBar: AppBar(title: const Text('Kasir • Pilot tunai'),
        actions: [IconButton(onPressed: _busy || !_ready ? null : () => _run(_refresh),
          icon: const Icon(Icons.refresh), tooltip: 'Muat ulang')]),
      body: SafeArea(child: ListView(padding: const EdgeInsets.all(16), children: [
        if (_busy) const LinearProgressIndicator(),
        Card(child: ListTile(
          leading: const Icon(Icons.point_of_sale),
          title: Text(_shift == null ? 'Buka shift melalui web' : 'Shift #${_shift!['id']}'),
          subtitle: Text(_shift == null ? 'Checkout memerlukan shift aktif.' :
            '${_shift!['transactions']} transaksi • ${_money.format(_shift!['sales'])}'),
        )),
        if (!_enabled) const Text('Penjualan pilot belum diaktifkan pada server atau koneksi belum siap.'),
        if (_message != null) Padding(padding: const EdgeInsets.all(8), child: Text(_message!)),
        if (_receipt != null) Card(child: ListTile(
          leading: const Icon(Icons.check_circle_outline),
          title: _receipt!['outcome'] == 'abandoned'
            ? const Text('Kunci ditutup tanpa penjualan')
            : Text('Bukti pembayaran historis • '+_receipt!['order_number'].toString()),
          subtitle: _receipt!['outcome'] == 'abandoned'
            ? const Text('Periksa uang fisik sebelum melanjutkan.')
            : Text('Kembalian saat transaksi '+_money.format(_receipt!['change'])+
                (_currentOrder == null ? '\nStatus terkini belum diperiksa.' :
                  '\nStatus terkini: '+(_currentOrder!['state'] == 'found'
                    ? _currentOrder!['payment_status'].toString() : _currentOrder!['state'].toString()))))),
        if (_pending != null) Card(child: Padding(padding: const EdgeInsets.all(16), child: Column(
          crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Text('Transaksi tertunda — jangan catat ulang'),
            if (!sameEpoch) const Text('Generasi server tidak cocok atau belum diketahui. Hubungi supervisor; hanya pencarian bukti tersedia.'),
            SelectableText('${_pending!['request_key']}'),
            Text('Total ${_money.format(_pending!['expected_total'])}'),
            Wrap(spacing: 8, children: [
              OutlinedButton(onPressed: _busy ? null : _lookup, child: const Text('Periksa bukti')),
              FilledButton(onPressed: _busy || !_enabled || !sameEpoch ? null : () => _run(_send),
                child: const Text('Ulangi kunci sama')),
              TextButton(onPressed: _busy || !sameEpoch ? null : _abandon, child: const Text('Selesaikan tanpa penjualan')),
            ]),
          ],
        ))),
        if (_pending == null) ...[
          Text('Produk • halaman $_page/$_last', style: Theme.of(context).textTheme.titleMedium),
          Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            IconButton(onPressed: _busy || _page <= 1 ? null : () => _run(() => _loadProducts(_page - 1)),
              icon: const Icon(Icons.chevron_left), tooltip: 'Sebelumnya'),
            IconButton(onPressed: _busy || _page >= _last ? null : () => _run(() => _loadProducts(_page + 1)),
              icon: const Icon(Icons.chevron_right), tooltip: 'Berikutnya'),
          ]),
          for (final p in _products) if (p['has_variants'] != true && p['has_modifiers'] != true)
            ListTile(
              title: Text('${p['name']}'),
              subtitle: Text(_money.format(num.tryParse('${p['price']}') ?? 0)),
              trailing: Row(mainAxisSize: MainAxisSize.min, children: [
                IconButton(onPressed: editable ? () => _change(p, -1) : null, icon: const Icon(Icons.remove)),
                Text('${_cart[p['id']] ?? 0}'),
                IconButton(onPressed: editable ? () => _change(p, 1) : null, icon: const Icon(Icons.add)),
              ]),
            ),
          const Divider(),
          Text('Keranjang', style: Theme.of(context).textTheme.titleLarge),
          for (final entry in _cart.entries) ListTile(
            title: Text('${_names[entry.key]} × ${entry.value}'),
            trailing: IconButton(icon: const Icon(Icons.delete_outline), onPressed: editable ? () {
              setState(() { _cart.remove(entry.key); _quote = null; });
            } : null)),
          TextField(controller: _discount, enabled: editable, keyboardType: TextInputType.number,
            onChanged: (_) => setState(() => _quote = null),
            decoration: const InputDecoration(labelText: 'Diskon Rp (jika diizinkan)')),
          OutlinedButton(onPressed: editable && _cart.isNotEmpty ? _price : null,
            child: const Text('Hitung total dari server')),
          if (_quote != null) ...[
            Text('Subtotal ${_money.format(_quote!['subtotal'])}'),
            Text('Diskon ${_money.format(_quote!['discount_amount'])}'),
            Text('Pajak ${_money.format(_quote!['tax_amount'])} • layanan ${_money.format(_quote!['service_charge'])}'),
            Text('Total ${_money.format(_quote!['total'])}', style: Theme.of(context).textTheme.headlineSmall),
            TextField(controller: _cash, enabled: editable, keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'Uang diterima (Rp)')),
            FilledButton(onPressed: editable ? _pay : null, child: const Text('Konfirmasi pembayaran tunai')),
          ],
        ],
      ])),
    ));
  }
}
