import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../services/api_service.dart';

/// Read-only, permission-scoped management workspace. No fabricated demo totals.
class InsightsScreen extends StatefulWidget {
  const InsightsScreen({super.key, required this.api,
    required this.reports, required this.inventory});
  final ApiService api;
  final bool reports, inventory;
  @override
  State<InsightsScreen> createState() => _InsightsScreenState();
}

class _InsightsScreenState extends State<InsightsScreen> {
  late final Uri _origin;
  late final int _epoch;
  late bool _sales;
  bool _busy = false;
  bool _reconcile = false;
  bool _credit=false;
  Map<String,dynamic>? _creditData;
  String _period = 'today', _status = 'all';
  int _page = 1;
  Map<String, dynamic>? _data;
  String? _error;

  @override
  void initState() {
    super.initState();
    _origin = widget.api.origin!;
    _epoch = widget.api.sessionEpoch;
    _sales = widget.reports;
    _load();
  }

  Future<void> _load() async {
    if (_busy) return;
    setState(() { _busy = true; _error = null; _data = null; _creditData=null; });
    try {
      final response = await widget.api.checkoutRequest('GET',
        _sales ? (_credit?'/insights/credit-aging':(_reconcile ? '/insights/reconciliation' : '/insights/dashboard')) : '/insights/inventory',
        origin: _origin, epoch: _epoch, queryParams: _sales
          ? {'period': _period} : {'status': _status, 'page': _page});
      if (mounted && widget.api.sessionEpoch == _epoch && widget.api.origin == _origin) setState(() {final result=Map<String,dynamic>.from(response.data as Map);if(_sales&&_credit){if(result['scope']!='pos_credit_orders_only')throw const FormatException('Credit scope');_creditData=result;}else{_data=result;}});
    } on DioException catch (e) {
      if (mounted) setState(() => _error = e.response?.statusCode == 403
        ? 'Akses laporan tidak diizinkan.' : 'Data terbaru belum tersedia. Coba lagi.');
    } catch (_) {
      if (mounted) setState(() => _error = 'Sesi atau respons server tidak valid.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  String _money(Object? amount) {
    final currency = _data?['currency'] as String? ?? 'IDR';
    return NumberFormat.simpleCurrency(name: currency, locale: 'id_ID')
      .format(num.tryParse(amount.toString()) ?? 0);
  }

  Widget _metric(String label, String value, IconData icon) =>
      Card(child: Padding(padding: const EdgeInsets.all(16), child: Column(
        crossAxisAlignment: CrossAxisAlignment.start, children: [
          Icon(icon, color: Theme.of(context).colorScheme.primary),
          const SizedBox(height: 12),
          Text(label, style: Theme.of(context).textTheme.labelLarge),
          const SizedBox(height: 4),
          Text(value, style: Theme.of(context).textTheme.titleLarge),
        ],
      )));

  @override
  Widget build(BuildContext context) {
    final data = _data;
    return Scaffold(
      appBar: AppBar(title: const Text('WePOS Insights'), actions: [
        IconButton(onPressed: _busy ? null : _load,
          tooltip: 'Muat ulang data aktual', icon: const Icon(Icons.refresh)),
      ]),
      body: SafeArea(child: ListView(padding: const EdgeInsets.all(16), children: [
        Text('Ringkasan operasional', style: Theme.of(context).textTheme.headlineSmall),
        const Text('WePOS by WFS Project • Data server • baca saja'),
        const SizedBox(height: 16),
        if (widget.reports && widget.inventory)
          SegmentedButton<bool>(
            segments: const [
              ButtonSegment(value: true, label: Text('Penjualan'), icon: Icon(Icons.insights)),
              ButtonSegment(value: false, label: Text('Stok'), icon: Icon(Icons.inventory_2_outlined)),
            ],
            selected: {_sales},
            onSelectionChanged: _busy ? null : (values) {
              setState(() { _sales = values.first; _page = 1; }); _load();
            },
          ),
        if(_sales) SwitchListTile(value:_credit,title:const Text('Piutang penjualan POS'),subtitle:const Text('Saldo berdasarkan replay jurnal; bukan kas shift'),onChanged:_busy?null:(v){setState(()=>_credit=v);_load();}),
        if(_sales&&!_credit) SwitchListTile(value:_reconcile,title:const Text('Rekonsiliasi payment ledger'),
          onChanged:_busy?null:(v){setState(()=>_reconcile=v);_load();}),
        const SizedBox(height: 12),
        if(!_sales||!_credit)DropdownButtonFormField<String>(
          key: ValueKey(_sales), initialValue: _sales ? _period : _status,
          decoration: InputDecoration(labelText: _sales ? 'Periode' : 'Kondisi stok',
            border: const OutlineInputBorder()),
          items: (_sales ? const {'today':'Hari ini','yesterday':'Kemarin','7days':'7 hari','30days':'30 hari'}
            : const {'all':'Semua','low':'Menipis','out':'Habis'}).entries
            .map((e) => DropdownMenuItem(value: e.key, child: Text(e.value))).toList(),
          onChanged: _busy ? null : (value) {
            if (value == null) return;
            setState(() { if (_sales) { _period = value; } else { _status = value; _page = 1; } });
            _load();
          }),
        if (_busy) const Padding(padding: EdgeInsets.symmetric(vertical: 16), child: LinearProgressIndicator()),
        if (_error != null) ListTile(title: Text(_error!), leading: const Icon(Icons.info_outline),
          trailing: TextButton(onPressed: _load, child: const Text('Ulangi'))),
        if(_creditData!=null)...[
          _metric('Outstanding POS',_money((_creditData!['total_minor'] as num)/100),Icons.account_balance_wallet_outlined),
          Text('Per '+_creditData!['as_of'].toString()),
          for(final r in _creditData!['data'] as List)Card(child:ListTile(title:Text('Order #'+r['order_id'].toString()+' · '+r['state'].toString()),subtitle:Text('Jatuh tempo '+r['due_date'].toString()+' · '+r['bucket'].toString()),trailing:Text(_money((r['outstanding_minor'] as num)/100)))),
        ],
        if (data != null) ...[
          const SizedBox(height: 12),
          Text('Diperbarui: '+(DateTime.tryParse(data['as_of'].toString())?.toLocal().toString() ?? '—'),
            style: Theme.of(context).textTheme.bodySmall),
          if (_sales && _reconcile) ...[
            _metric('Tagihan lunas', _money(data['summary']['billed']), Icons.receipt_long),
            _metric('Payment ledger', _money(data['summary']['posted']), Icons.payments_outlined),
            _metric('Selisih', _money(data['summary']['difference']), Icons.balance),
            _metric('Order berselisih', data['summary']['mismatches'].toString(), Icons.warning_amber),
            _metric('Refund disetujui', _money(data['summary']['refund_amount']), Icons.undo),
            const Text('Menurut tanggal order dibuat dan tanggal refund disetujui; bukan settlement bank.'),
            if(data['finance_evidence'] is Map)Card(child:Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
              Text('Mutasi jurnal internal',style:Theme.of(context).textTheme.titleLarge),
              const Text('Periode terpilih saja. Non-tunai adalah clearing, bukan settlement.'),
              if(data['finance_evidence']['journal_complete']!=true)const Text('Bukti jurnal tidak lengkap atau melampaui batas.'),
              for(final a in data['finance_evidence']['accounts'] as List)ListTile(title:Text(a['account'].toString()),
                subtitle:Text('Debit '+_money((a['debit'] as num)/100)+' · Kredit '+_money((a['credit'] as num)/100))),
              if(data['finance_evidence']['payable'] is Map)...[
                const Text('Mutasi payable pilot · bukan saldo utang lengkap'),
                if(data['finance_evidence']['payable']['complete']==true)...[
                  for(final key in ['invoice_minor','credit_minor','reversal_minor','payment_minor','payment_reversal_minor','movement_minor'])ListTile(title:Text(key),trailing:Text(_money((data['finance_evidence']['payable'][key] as num)/100))),
                ]else const Text('Bukti payable tidak lengkap.'),
              ],
              if(data['finance_evidence']['pos_credit'] is Map)...[
                const Text('Kredit POS · berdasarkan waktu posting'),
                if(data['finance_evidence']['pos_credit']['complete']==true)...[
                  for(final key in ['issued_gross_minor','issued_ar_minor','deposit_minor','noncash_deposit_minor','noncash_refunded_minor','cash_collection_minor','external_collection_minor','cash_reverse_minor','external_reverse_minor','void_gross_minor','deposit_refunded_minor'])ListTile(title:Text(key),trailing:Text(_money((data['finance_evidence']['pos_credit'][key] as num)/100))),
                  const Text('Penerimaan piutang bukan penjualan baru. Kas sudah termasuk log laci.'),
                ]else const Text('Bukti periode kredit tidak lengkap.'),
              ],
              if(data['finance_evidence']['receivable'] is Map)...[
                const Text('Piutang pembukaan · mutasi periode'),
                if(data['finance_evidence']['receivable']['complete']==true)...[
                  for(final key in ['opening_minor','collection_minor','reversal_minor','movement_minor'])ListTile(title:Text(key),trailing:Text(_money((data['finance_evidence']['receivable'][key] as num)/100))),
                ]else const Text('Bukti piutang tidak lengkap.'),
              ],
              if(data['finance_evidence']['actual_cost'] is Map)...[
                const Text('COGS snapshot biaya akuisisi · posting GL terpisah'),
                if(data['finance_evidence']['actual_cost']['complete']==true)...[
                  ListTile(title:const Text('Biaya penjualan aktual'),trailing:Text(_money((data['finance_evidence']['actual_cost']['sale_minor'] as num)/100))),
                  ListTile(title:const Text('Reversal biaya aktual'),trailing:Text(_money((data['finance_evidence']['actual_cost']['reversal_minor'] as num)/100))),
                ]else const Text('Bukti biaya aktual tidak lengkap.'),
              ],
              if(data['finance_evidence']['references_complete']==true)...[
                const Text('Referensi non-posting'),
                ListTile(title:const Text('Standar biaya penjualan'),trailing:Text(_money((data['finance_evidence']['cost_sale_minor'] as num)/100))),
                ListTile(title:const Text('Standar biaya reversal'),trailing:Text(_money((data['finance_evidence']['cost_reversal_minor'] as num)/100))),
                ListTile(title:const Text('Dokumen kredit supplier'),trailing:Text(_money((data['finance_evidence']['approved_credit_minor'] as num)/100))),
              ]else const Text('Referensi tidak lengkap atau melampaui batas.'),
            ]))),
            if(data['procurement_reference'] is Map)Card(child:Padding(padding:const EdgeInsets.all(16),child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
              Text('Bukti nilai procurement',style:Theme.of(context).textTheme.titleLarge),
              const Text('Referensi penerimaan parsial dan retur fisik. Bukan utang, kredit supplier, settlement, atau COGS.'),
              if(data['procurement_reference']['complete']!=true)Text(data['procurement_reference']['limit_exceeded']==true?'Batas mutasi terlampaui; nilai tidak dihitung.':'Mutasi tidak valid: '+data['procurement_reference']['invalid_rows'].toString()+'. Hanya subset valid.'),
              if(data['procurement_reference']['limit_exceeded']!=true)...[
                ListTile(title:const Text('Penerimaan teramati'),subtitle:Text(data['procurement_reference']['receipt_rows'].toString()+' mutasi'),trailing:Text(data['procurement_reference']['receipt_value'].toString()+' '+data['currency'].toString())),
                ListTile(title:const Text('Retur fisik teramati'),subtitle:Text(data['procurement_reference']['return_rows'].toString()+' mutasi'),trailing:Text(data['procurement_reference']['return_value'].toString()+' '+data['currency'].toString())),
              ],
            ]))),
            for(final day in data['daily'] as List) ListTile(title:Text(day['day'].toString()),
              subtitle:Text('Ledger '+_money(day['posted'])),trailing:Text(_money(day['billed']))),
            Text('Order perlu diperiksa',style:Theme.of(context).textTheme.titleMedium),
            for(final m in data['mismatches'] as List) Card(child:ListTile(title:Text(m['order_number'].toString()),
              subtitle:Text('Tagihan '+_money(m['billed'])+' • Ledger '+_money(m['posted'])))),
          ] else if (_sales) ...[
            _metric('Penjualan bersih', _money(data['revenue']), Icons.payments_outlined),
            Row(children: [
              Expanded(child: _metric('Transaksi', data['transactions'].toString(), Icons.receipt_long)),
              Expanded(child: _metric('Shift aktif', data['open_shifts'].toString(), Icons.schedule)),
            ]),
            _metric('Rata-rata transaksi', _money(data['average_order']), Icons.show_chart),
            const SizedBox(height: 12),
            Text('Metode pembayaran', style: Theme.of(context).textTheme.titleMedium),
            if ((data['payments'] as List).isEmpty) const ListTile(title: Text('Tidak ada pembayaran pada periode ini.')),
            for (final payment in data['payments'] as List)
              ListTile(title: Text(payment['method'].toString()), trailing: Text(_money(payment['total']))),
            Text('Zona waktu laporan: '+data['timezone'].toString()),
          ] else ...[
            Row(children: [
              Expanded(child: _metric('Stok menipis', data['summary']['low'].toString(), Icons.warning_amber)),
              Expanded(child: _metric('Stok habis', data['summary']['out'].toString(), Icons.remove_shopping_cart)),
            ]),
            Text('Produk terlacak: '+data['summary']['tracked'].toString()),
            if ((data['data'] as List).isEmpty) const ListTile(title: Text('Tidak ada produk yang sesuai.')),
            for (final product in data['data'] as List)
              Card(child: ListTile(
                title: Text(product['name'].toString()),
                subtitle: Text('Batas minimum: '+product['threshold'].toString()),
                trailing: Text(product['stock'].toString()+' '+(product['unit'] ?? '').toString()),
              )),
            Row(mainAxisAlignment: MainAxisAlignment.center, children: [
              IconButton(onPressed: _busy || _page <= 1 ? null : () { _page--; _load(); },
                icon: const Icon(Icons.chevron_left), tooltip: 'Sebelumnya'),
              Text('$_page / '+data['meta']['last_page'].toString()),
              IconButton(onPressed: _busy || _page >= (data['meta']['last_page'] as int) ? null : () { _page++; _load(); },
                icon: const Icon(Icons.chevron_right), tooltip: 'Berikutnya'),
            ]),
          ],
        ],
      ])),
    );
  }
}
