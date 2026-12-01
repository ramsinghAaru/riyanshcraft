import 'package:flutter/material.dart';

import '../../../../domain/models/commerce_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/brand_app_bar.dart';
import '../../../core/widgets/status_chip.dart';

class TrackOrderScreen extends StatefulWidget {
  const TrackOrderScreen({super.key});

  @override
  State<TrackOrderScreen> createState() => _TrackOrderScreenState();
}

class _TrackOrderScreenState extends State<TrackOrderScreen> {
  final _orderCtrl = TextEditingController();
  final _verifyCtrl = TextEditingController();
  bool _loading = false;
  CustomerOrder? _order;
  String? _error;

  static const _steps = [
    'Placed',
    'Accepted',
    'Ready to Pick',
    'Handed Over',
    'In Transit',
    'Delivered',
  ];

  @override
  void dispose() {
    _orderCtrl.dispose();
    _verifyCtrl.dispose();
    super.dispose();
  }

  Future<void> _lookup() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final order = await AppScope.of(context).marketplaceRepo.trackOrder(
            orderNumber: _orderCtrl.text,
            verify: _verifyCtrl.text,
          );
      setState(() => _order = order);
    } catch (e) {
      setState(() {
        _order = null;
        _error = e.toString();
      });
    } finally {
      setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: const BrandAppBar(title: 'Order Tracker'),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Track Your Handcrafted Order', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
                  const SizedBox(height: 6),
                  const Text(
                    'Enter Order #, Sub-Order #, or Courier AWB alongside your delivery PIN code, mobile number, or email.',
                    style: TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _orderCtrl,
                    decoration: const InputDecoration(labelText: 'Order # / Sub-Order # / AWB *'),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: _verifyCtrl,
                    decoration: const InputDecoration(labelText: 'PIN Code / Phone / Email *'),
                  ),
                  const SizedBox(height: 14),
                  SizedBox(
                    width: double.infinity,
                    child: ElevatedButton(
                      onPressed: _loading ? null : _lookup,
                      child: Text(_loading ? 'Locating Shipment...' : 'Track Order →'),
                    ),
                  ),
                ],
              ),
            ),
          ),
          if (_error != null)
            Padding(
              padding: const EdgeInsets.only(top: 12),
              child: Card(
                color: const Color(0xFFFFDAD6),
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Text(_error!, style: const TextStyle(color: RiyanshTheme.danger)),
                ),
              ),
            ),
          if (_order != null) ...[
            const SizedBox(height: 14),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text(_order!.orderNumber, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                        StatusChip(label: _order!.orderStatus),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text('Total: ${RiyanshTheme.formatInr(_order!.grandTotal)} • Shipping: Free (₹0.00)'),
                    const Divider(height: 20),
                    ..._order!.vendorOrders.map((vo) {
                      final activeStep = vo.stepIndex;
                      return Padding(
                        padding: const EdgeInsets.only(bottom: 14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              '${vo.shopName ?? 'Artisan Studio'} (${vo.subOrderNumber})',
                              style: const TextStyle(fontWeight: FontWeight.w700),
                            ),
                            if (vo.trackingNumber != null && vo.trackingNumber!.isNotEmpty)
                              Text('AWB: ${vo.trackingNumber}', style: const TextStyle(fontSize: 12, color: RiyanshTheme.terracotta)),
                            const SizedBox(height: 8),
                            Wrap(
                              spacing: 6,
                              runSpacing: 6,
                              children: List.generate(_steps.length, (i) {
                                final done = i <= activeStep;
                                return Chip(
                                  visualDensity: VisualDensity.compact,
                                  backgroundColor: done ? RiyanshTheme.mintPill : RiyanshTheme.warmSurface,
                                  label: Text(
                                    _steps[i],
                                    style: TextStyle(
                                      fontSize: 10,
                                      fontWeight: done ? FontWeight.w700 : FontWeight.w500,
                                      color: done ? RiyanshTheme.forestGreen : RiyanshTheme.textMuted,
                                    ),
                                  ),
                                );
                              }),
                            ),
                          ],
                        ),
                      );
                    }),
                  ],
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}
