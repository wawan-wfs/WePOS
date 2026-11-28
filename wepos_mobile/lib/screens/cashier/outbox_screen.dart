import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../services/checkout_outbox.dart';
import '../../services/checkout_service.dart';
import '../../utils/money.dart';

class OutboxScreen extends StatefulWidget {
  const OutboxScreen({
    super.key,
    required this.checkout,
    required this.origin,
  });

  final CheckoutService checkout;
  final String origin;

  @override
  State<OutboxScreen> createState() => _OutboxScreenState();
}

class _OutboxScreenState extends State<OutboxScreen> {
  List<OutboxEntry>? _entries;
  bool _busy = false;
  bool _changed = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final entries = await widget.checkout.entries();
    if (mounted) {
      setState(() {
        _entries = entries.reversed.toList();
      });
    }
  }

  Future<void> _sync() async {
    setState(() => _busy = true);
    try {
      final report = await widget.checkout.sync(widget.origin);
      _changed = true;
      if (!mounted) return;
      await _load();
      if (!mounted) return;
      final message = report.authRequired
          ? 'Sesi berakhir. Masuk lagi untuk mengirim antrean.'
          : report.offline
          ? 'Belum ada koneksi. ${report.pending} checkout menunggu.'
          : '${report.sent} terkirim, ${report.pending} menunggu, '
                '${report.needsAttention} perlu tindakan.';
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(message)));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _retry(OutboxEntry entry) async {
    await widget.checkout.retry(entry.localId);
    _changed = true;
    await _sync();
  }

  Future<void> _discard(OutboxEntry entry) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Hapus dari antrean?'),
        content: Text(
          entry.isConfirmed
              ? 'Struk sudah tersimpan di server; hanya catatan lokal yang dihapus.'
              : 'Checkout ini belum dikonfirmasi server. Pastikan pelanggan '
                    'belum membayar sebelum menghapus.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('Hapus'),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    await widget.checkout.discard(entry.localId);
    _changed = true;
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final entries = _entries;

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) Navigator.of(context).pop(_changed);
      },
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Antrean checkout'),
          actions: [
            IconButton(
              tooltip: 'Kirim semua',
              onPressed: _busy ? null : _sync,
              icon: _busy
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const Icon(Icons.sync),
            ),
          ],
        ),
        body: entries == null
            ? const Center(child: CircularProgressIndicator())
            : entries.isEmpty
                ? const Center(child: Text('Antrean kosong.'))
                : ListView.separated(
                    padding: const EdgeInsets.all(12),
                    itemCount: entries.length,
                    separatorBuilder: (_, __) => const SizedBox(height: 8),
                    itemBuilder: (context, index) {
                      final entry = entries[index];
                      return Card(
                        margin: EdgeInsets.zero,
                        child: Padding(
                          padding: const EdgeInsets.all(12),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  _statusChip(theme, entry.status),
                                  const Spacer(),
                                  Text(
                                    DateFormat(
                                      'dd MMM HH:mm',
                                    ).format(entry.updatedAt.toLocal()),
                                    style: theme.textTheme.bodySmall,
                                  ),
                                ],
                              ),
                              const SizedBox(height: 8),
                              Text(
                                entry.orderNumber ??
                                    'Kunci ${entry.idempotencyKey.substring(0, 12)}…',
                                style: theme.textTheme.titleSmall,
                              ),
                              if (entry.total != null)
                                Text(
                                  'Total ${formatMoney(entry.total!)}',
                                  style: theme.textTheme.bodyMedium,
                                ),
                              if (entry.lastError != null)
                                Padding(
                                  padding: const EdgeInsets.only(top: 4),
                                  child: Text(
                                    entry.lastError!,
                                    style: theme.textTheme.bodySmall?.copyWith(
                                      color: theme.colorScheme.error,
                                    ),
                                  ),
                                ),
                              const SizedBox(height: 4),
                              Text(
                                'Percobaan ${entry.attempts}',
                                style: theme.textTheme.bodySmall,
                              ),
                              const SizedBox(height: 4),
                              Row(
                                mainAxisAlignment: MainAxisAlignment.end,
                                children: [
                                  if (!entry.isConfirmed &&
                                      entry.status != OutboxStatus.sending)
                                    TextButton(
                                      onPressed: () => _retry(entry),
                                      child: const Text('Kirim ulang'),
                                    ),
                                  if (!entry.isConfirmed)
                                    TextButton(
                                      onPressed: () => _discard(entry),
                                      child: const Text('Hapus'),
                                    ),
                                  if (entry.isConfirmed)
                                    TextButton(
                                      onPressed: () => _discard(entry),
                                      child: const Text('Bersihkan'),
                                    ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      );
                    },
                  ),
      ),
    );
  }

  Widget _statusChip(ThemeData theme, OutboxStatus status) {
    final (label, color) = switch (status) {
      OutboxStatus.pending => ('Menunggu', theme.colorScheme.tertiary),
      OutboxStatus.sending => ('Mengirim', theme.colorScheme.primary),
      OutboxStatus.confirmed => ('Terkonfirmasi', Colors.green),
      OutboxStatus.needsAttention => ('Perlu tindakan', theme.colorScheme.error),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Text(
        label,
        style: theme.textTheme.labelSmall?.copyWith(color: color),
      ),
    );
  }
}
