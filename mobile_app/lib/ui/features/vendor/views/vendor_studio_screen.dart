import 'package:flutter/material.dart';

import '../../../../domain/models/vendor_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/account_security_dialogs.dart';
import '../../../core/widgets/status_chip.dart';
import '../../../core/widgets/theme_png_icon.dart';
import '../view_models/vendor_view_model.dart';

class VendorStudioScreen extends StatefulWidget {
  const VendorStudioScreen({super.key});

  @override
  State<VendorStudioScreen> createState() => _VendorStudioScreenState();
}

class _VendorStudioScreenState extends State<VendorStudioScreen> {
  VendorViewModel? _vm;
  int _activeTab = 0; // 0 = Orders, 1 = Craft Catalog
  String _orderStageFilter = 'all';

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_vm == null) {
      final appState = AppScope.of(context);
      final isApproved = appState.user?.vendorProfile?.isApproved ?? false;
      _vm = VendorViewModel(vendorRepository: appState.vendorRepo)
        ..loadAll(isApproved: isApproved);
    }
  }

  @override
  void dispose() {
    _vm?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final appState = AppScope.of(context);
    final vendor = appState.user?.vendorProfile;
    final vm = _vm!;

    return Scaffold(
      appBar: AppBar(title: const Text('Vendor Operational Studio')),
      body: AnimatedBuilder(
        animation: vm,
        builder: (context, _) {
          return RefreshIndicator(
            onRefresh: () => vm.loadAll(isApproved: vendor?.isApproved ?? false),
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (vendor != null && !vendor.isApproved)
                  Card(
                    color: const Color(0xA6FFDCC2),
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          StatusChip(label: 'Application: ${vendor.approvalStatus}'),
                          const SizedBox(height: 8),
                          const Text(
                            'Your shop unlocks product uploads once Super Admin approves your KYC registration (no email OTP required; ₹0 subscription fee).',
                            style: TextStyle(fontSize: 12.5),
                          ),
                        ],
                      ),
                    ),
                  ),
                const SizedBox(height: 12),

                // Stats Bento
                Row(
                  children: [
                    _statCard('Products', '${vm.stats.productCount} / ∞', 'plans'),
                    const SizedBox(width: 10),
                    _statCard('Pending Orders', '${vm.stats.pendingOrdersCount}', 'orders'),
                  ],
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    _statCard('Bank Payouts', RiyanshTheme.formatInr(vm.stats.totalSales), 'payments'),
                    const SizedBox(width: 10),
                    _statCard('Return Deductions', RiyanshTheme.formatInr(vm.stats.returnDeductions), 'logs'),
                  ],
                ),
                const SizedBox(height: 16),

                const SizedBox(height: 16),

                // Studio Mode Switch (Incoming Orders vs My Craft Catalog)
                Row(
                  children: [
                    Expanded(
                      child: ChoiceChip(
                        label: Center(
                          child: Text(
                            'Orders (${vm.orders.length})',
                            style: TextStyle(
                              color: _activeTab == 0 ? Colors.white : RiyanshTheme.woodMedium,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                        selected: _activeTab == 0,
                        selectedColor: RiyanshTheme.forestAccent,
                        backgroundColor: RiyanshTheme.warmSurface,
                        onSelected: (_) => setState(() => _activeTab = 0),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: ChoiceChip(
                        label: Center(
                          child: Text(
                            'Craft Catalog (${vm.products.length})',
                            style: TextStyle(
                              color: _activeTab == 1 ? Colors.white : RiyanshTheme.woodMedium,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                        selected: _activeTab == 1,
                        selectedColor: RiyanshTheme.forestAccent,
                        backgroundColor: RiyanshTheme.warmSurface,
                        onSelected: (_) => setState(() => _activeTab = 1),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 14),

                if (_activeTab == 0) ...[
                  Text('Recent & Incoming Orders', style: RiyanshTheme.serifHeading(18)),
                  const SizedBox(height: 8),
                  SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    child: Row(
                      children: [
                        for (final stage in const [
                          ('all', 'All'),
                          ('pending', 'Pending'),
                          ('confirmed', 'Confirmed'),
                          ('processing', 'Ready to Pick'),
                        ])
                          Padding(
                            padding: const EdgeInsets.only(right: 8),
                            child: ChoiceChip(
                              label: Text(
                                stage.$2,
                                style: TextStyle(
                                  fontSize: 12,
                                  color: _orderStageFilter == stage.$1 ? Colors.white : RiyanshTheme.woodMedium,
                                ),
                              ),
                              selected: _orderStageFilter == stage.$1,
                              selectedColor: RiyanshTheme.forestAccent,
                              backgroundColor: RiyanshTheme.warmSurface,
                              onSelected: (_) => setState(() => _orderStageFilter = stage.$1),
                            ),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 10),
                  if (vm.orders.isEmpty)
                    const Card(
                      child: Padding(
                        padding: EdgeInsets.all(18),
                        child: Text('No studio orders yet.'),
                      ),
                    )
                  else
                    ...vm.orders.where((o) {
                      if (_orderStageFilter == 'all') return true;
                      return o.status == _orderStageFilter;
                    }).map((ord) => Card(
                          margin: const EdgeInsets.only(bottom: 10),
                          child: Padding(
                            padding: const EdgeInsets.all(14),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                  children: [
                                    Text(ord.subOrderNumber, style: const TextStyle(fontWeight: FontWeight.w700)),
                                    StatusChip(label: ord.status),
                                  ],
                                ),
                                const SizedBox(height: 4),
                                Text(
                                  'Bank Transfer Amount: ${RiyanshTheme.formatInr(ord.vendorNetAmount)}',
                                  style: const TextStyle(fontWeight: FontWeight.w600, color: RiyanshTheme.forestGreen),
                                ),
                                if (ord.items.isNotEmpty) ...[
                                  const SizedBox(height: 6),
                                  ...ord.items.map((it) => Text(
                                        '• ${it.productName}${it.variantName != null ? ' (${it.variantName})' : ''} × ${it.quantity}',
                                        style: const TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary),
                                      )),
                                ],
                                if (ord.returnPayoutDeduction > 0)
                                  Text(
                                    'Return Deduction: -${RiyanshTheme.formatInr(ord.returnPayoutDeduction)}',
                                    style: const TextStyle(color: RiyanshTheme.danger, fontSize: 12),
                                  ),
                                if (ord.status == 'pending' || ord.status == 'confirmed')
                                  Padding(
                                    padding: const EdgeInsets.only(top: 10),
                                    child: Wrap(
                                      spacing: 8,
                                      children: [
                                        if (ord.status == 'pending')
                                          OutlinedButton(
                                            onPressed: () => vm.updateOrderStatus(ord.id, 'confirmed'),
                                            child: const Text('Accept Order'),
                                          ),
                                        if (ord.status == 'confirmed')
                                          ElevatedButton(
                                            onPressed: () => vm.updateOrderStatus(ord.id, 'processing'),
                                            child: const Text('Mark Ready to Pick'),
                                          ),
                                      ],
                                    ),
                                  ),
                              ],
                            ),
                          ),
                        )),
                ] else ...[
                  Text('My Craft Products', style: RiyanshTheme.serifHeading(18)),
                  const SizedBox(height: 8),
                  if (vm.products.isEmpty)
                    const Card(
                      child: Padding(
                        padding: EdgeInsets.all(18),
                        child: Text('No craft products uploaded yet. Add or bulk upload products via the Web Vendor Portal.'),
                      ),
                    )
                  else
                    ...vm.products.map((prod) => Card(
                          margin: const EdgeInsets.only(bottom: 10),
                          child: ListTile(
                            title: Text(prod.name, style: RiyanshTheme.serifHeading(14.5)),
                            subtitle: Text(
                              'Stock ID: ${prod.sku}${prod.clientSku != null && prod.clientSku!.isNotEmpty ? ' • Client: ${prod.clientSku}' : ''} • Qty: ${prod.stockQuantity} • Website: ${RiyanshTheme.formatInr(prod.displayPrice)}',
                              style: const TextStyle(fontSize: 12),
                            ),
                            trailing: StatusChip(label: prod.status),
                          ),
                        )),
                ],
                const SizedBox(height: 18),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('Vendor Account & Security', style: RiyanshTheme.serifHeading(16)),
                        const SizedBox(height: 4),
                        const Text(
                          'Manage your profile details, change password, or permanently close your vendor account.',
                          style: TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary),
                        ),
                        const SizedBox(height: 10),
                        Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            OutlinedButton.icon(
                              onPressed: () => showEditProfileDialog(context),
                              icon: const Icon(Icons.person_outline, size: 16),
                              label: const Text('Edit Profile'),
                            ),
                            OutlinedButton.icon(
                              onPressed: () => showChangePasswordDialog(context),
                              icon: const Icon(Icons.lock_outline, size: 16),
                              label: const Text('Change Password'),
                            ),
                            OutlinedButton.icon(
                              style: OutlinedButton.styleFrom(
                                foregroundColor: RiyanshTheme.danger,
                                side: const BorderSide(color: RiyanshTheme.danger),
                              ),
                              onPressed: () => showDeleteAccountDialog(context),
                              icon: const Icon(Icons.delete_forever_outlined, size: 16),
                              label: const Text('Delete Account'),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  Widget _statCard(String label, String value, String iconPng) {
    return Expanded(
      child: Card(
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Row(
            children: [
              ThemePngIcon(iconPng, size: 28),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(label.toUpperCase(), style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w700, color: RiyanshTheme.terracotta)),
                    const SizedBox(height: 2),
                    Text(value, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: RiyanshTheme.forestGreen)),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
