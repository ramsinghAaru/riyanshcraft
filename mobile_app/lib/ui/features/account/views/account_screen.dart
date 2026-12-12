import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';

import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/account_security_dialogs.dart';
import '../../../core/widgets/brand_app_bar.dart';
import '../../../core/widgets/status_chip.dart';
import '../../../core/widgets/theme_png_icon.dart';
import '../../../../domain/models/commerce_models.dart';
import '../view_models/account_view_model.dart';
import 'invoice_sheet.dart';

class AccountScreen extends StatefulWidget {
  const AccountScreen({super.key});

  @override
  State<AccountScreen> createState() => _AccountScreenState();
}

class _AccountScreenState extends State<AccountScreen> {
  AccountViewModel? _vm;
  int? _reorderingOrderId;
  String _orderFilter = 'all';

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final appState = AppScope.of(context);
    if (_vm == null) {
      _vm = AccountViewModel(customerRepository: appState.customerRepo);
      if (appState.user != null) {
        _vm!.loadAll();
      }
    }
  }

  @override
  void dispose() {
    _vm?.dispose();
    super.dispose();
  }

  Future<void> _requestReturnDialog(int vendorOrderId) async {
    final ctrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Request 7-Day Return / Replacement'),
        content: TextField(
          controller: ctrl,
          maxLines: 3,
          decoration: const InputDecoration(
            labelText: 'Describe reason / transit issue *',
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Submit')),
        ],
      ),
    );
    if (ok == true && mounted && ctrl.text.trim().isNotEmpty) {
      try {
        await _vm!.requestReturn(vendorOrderId: vendorOrderId, reason: ctrl.text);
        if (mounted) showAppSnack(context, 'Return request submitted.');
      } catch (e) {
        if (mounted) showAppSnack(context, e.toString(), isError: true);
      }
    }
  }

  Future<void> _handleReorder(int orderId, {int? vendorOrderId}) async {
    setState(() => _reorderingOrderId = orderId);
    try {
      final res = await _vm!.reorderOrder(orderId, vendorOrderId: vendorOrderId);
      if (!mounted) return;
      AppScope.of(context).setCart(res.cart);
      showAppSnack(context, res.message);
      context.go('/cart');
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _reorderingOrderId = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final appState = AppScope.of(context);
    final user = appState.user;

    if (user == null) {
      return Scaffold(
        appBar: const BrandAppBar(title: 'Account & Studio'),
        body: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            Card(
              child: Padding(
                padding: const EdgeInsets.all(20),
                child: Column(
                  children: [
                    Image.asset('assets/images/riyansh-logo.png', height: 52),
                    const SizedBox(height: 12),
                    const Text('RIYANSH LIVING Portal', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
                    const SizedBox(height: 6),
                    const Text(
                      'Sign in as a Customer or Artisan Vendor, or create a new account to shop or sell handcrafted decor.',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary),
                    ),
                    const SizedBox(height: 16),
                    SizedBox(
                      width: double.infinity,
                      child: ElevatedButton(
                        onPressed: () => context.push('/login'),
                        child: const Text('Sign In →'),
                      ),
                    ),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: OutlinedButton(
                            onPressed: () => context.push('/register/customer'),
                            child: const Text('Customer Sign Up'),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: OutlinedButton(
                            onPressed: () => context.push('/register/vendor'),
                            child: const Text('Vendor Sign Up'),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 14),
            _infoTile('How Buying & Selling Works', '/how-it-works', 'guide'),
            _infoTile('FAQs & Web Help Desk', '/help-desk', 'support'),
            _infoTile('Privacy Policy (DPDP Act 2023)', '/pages/privacy-policy', 'logs'),
            _infoTile('Grievance & E-Commerce Compliance', '/pages/grievance-compliance', 'vendors'),
          ],
        ),
      );
    }

    final vm = _vm!;
    final push = AppScope.of(context).push;
    return Scaffold(
      appBar: BrandAppBar(title: user.isVendor ? 'Vendor Account' : 'My Account'),
      body: AnimatedBuilder(
        animation: vm,
        builder: (context, _) {
          return RefreshIndicator(
            onRefresh: vm.loadAll,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                // Profile & Wallet Header
                Card(
                  color: RiyanshTheme.forestGreen,
                  child: Padding(
                    padding: const EdgeInsets.all(18),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    user.name,
                                    style: const TextStyle(color: Colors.white, fontSize: 19, fontWeight: FontWeight.w700),
                                  ),
                                  Text(user.email, style: const TextStyle(color: Color(0xFFB2CDBD), fontSize: 12)),
                                ],
                              ),
                            ),
                            StatusChip(label: user.primaryRole.replaceAll('_', ' ')),
                          ],
                        ),
                        const SizedBox(height: 14),
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                const Text('Store Wallet Balance', style: TextStyle(color: Color(0xFFB2CDBD), fontSize: 11)),
                                Text(
                                  RiyanshTheme.formatInr(vm.wallet.walletBalance),
                                  style: const TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w700),
                                ),
                              ],
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),

                ListenableBuilder(
                  listenable: push,
                  builder: (context, _) {
                    if (!push.available) return const SizedBox.shrink();
                    return SwitchListTile(
                      title: const Text('Push notifications'),
                      subtitle: const Text('Order updates and marketplace alerts'),
                      value: push.enabled,
                      onChanged: push.busy ? null : (enabled) async {
                        try {
                          await push.setEnabled(enabled);
                        } catch (error) {
                          if (context.mounted) showAppSnack(context, error.toString(), isError: true);
                        }
                      },
                    );
                  },
                ),

                if (user.isVendor) ...[
                  ElevatedButton.icon(
                    onPressed: () => context.push('/vendor-studio'),
                    icon: const Icon(Icons.storefront),
                    label: const Text('Open Vendor Operational Studio →'),
                  ),
                  const SizedBox(height: 12),
                ],

                const Text(
                  'PATRON ARCHIVES',
                  style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w700, letterSpacing: 1.0, color: RiyanshTheme.terracottaClay),
                ),
                Text('Order History & Heirlooms', style: RiyanshTheme.serifHeading(19)),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  children: [
                    for (final tab in const [
                      ('all', 'All'),
                      ('active', 'Active'),
                      ('delivered', 'Delivered'),
                    ])
                      ChoiceChip(
                        label: Text(
                          tab.$2,
                          style: TextStyle(
                            color: _orderFilter == tab.$1 ? Colors.white : RiyanshTheme.woodMedium,
                            fontSize: 12,
                          ),
                        ),
                        selected: _orderFilter == tab.$1,
                        selectedColor: RiyanshTheme.forestAccent,
                        backgroundColor: RiyanshTheme.warmSurface,
                        onSelected: (_) => setState(() => _orderFilter = tab.$1),
                      ),
                  ],
                ),
                const SizedBox(height: 10),
                if (vm.loading)
                  const Center(child: Padding(padding: EdgeInsets.all(24), child: CircularProgressIndicator()))
                else if (vm.orders.isEmpty)
                  const Card(
                    child: Padding(
                      padding: EdgeInsets.all(20),
                      child: Text('No orders placed yet.'),
                    ),
                  )
                else
                  ...vm.orders.where((ord) {
                    if (_orderFilter == 'active') {
                      return ord.orderStatus != 'delivered' && ord.orderStatus != 'cancelled' && ord.orderStatus != 'refunded';
                    }
                    if (_orderFilter == 'delivered') {
                      return ord.orderStatus == 'delivered';
                    }
                    return true;
                  }).map((ord) {
                    final canCancel = ord.orderStatus == 'pending' || ord.orderStatus == 'confirmed';
                    final reordering = _reorderingOrderId == ord.id;
                    return Card(
                      margin: const EdgeInsets.only(bottom: 12),
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [
                                Expanded(
                                  child: Text(
                                    ord.orderNumber,
                                    style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
                                  ),
                                ),
                                StatusChip(label: ord.orderStatus),
                              ],
                            ),
                            const SizedBox(height: 4),
                            Text(
                              'Total: ${RiyanshTheme.formatInr(ord.grandTotal)} • Shipping: ${ord.shippingTotal <= 0 ? 'Free (₹0)' : RiyanshTheme.formatInr(ord.shippingTotal)} • ${ord.paymentMethod.toUpperCase()}',
                              style: const TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary),
                            ),
                            const Divider(height: 16),
                            ...ord.vendorOrders.map((vo) {
                              final canReturn = vo.status == 'delivered' || vo.status == 'shipped';
                              final isClosed = vo.status == 'cancelled' || vo.status == 'refunded' || vo.status == 'returned';
                              final activeStep = vo.stepIndex;
                              return Padding(
                                padding: const EdgeInsets.only(bottom: 10),
                                child: Container(
                                  padding: const EdgeInsets.all(10),
                                  decoration: BoxDecoration(
                                    color: RiyanshTheme.warmSurface,
                                    borderRadius: BorderRadius.circular(10),
                                    border: Border.all(color: RiyanshTheme.linenBorder),
                                  ),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                        children: [
                                          Expanded(
                                            child: Text(
                                              '${vo.shopName ?? 'Atelier'} (${vo.subOrderNumber})',
                                              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                                            ),
                                          ),
                                          StatusChip(label: vo.status),
                                        ],
                                      ),
                                      if (!isClosed) ...[
                                        const SizedBox(height: 8),
                                        Row(
                                          children: List.generate(VendorOrderSummary.stageLabels.length, (idx) {
                                            final done = idx <= activeStep;
                                            return Expanded(
                                              child: Padding(
                                                padding: EdgeInsets.only(right: idx < VendorOrderSummary.stageLabels.length - 1 ? 3 : 0),
                                                child: Column(
                                                  children: [
                                                    Container(
                                                      height: 4,
                                                      decoration: BoxDecoration(
                                                        color: done ? RiyanshTheme.forestGreen : RiyanshTheme.linenBorder,
                                                        borderRadius: BorderRadius.circular(4),
                                                      ),
                                                    ),
                                                    const SizedBox(height: 3),
                                                    Text(
                                                      VendorOrderSummary.stageLabels[idx],
                                                      maxLines: 1,
                                                      overflow: TextOverflow.ellipsis,
                                                      style: TextStyle(
                                                        fontSize: 9,
                                                        fontWeight: done ? FontWeight.w700 : FontWeight.w400,
                                                        color: done ? RiyanshTheme.forestGreen : RiyanshTheme.textMuted,
                                                      ),
                                                    ),
                                                  ],
                                                ),
                                              ),
                                            );
                                          }),
                                        ),
                                      ],
                                      if (vo.items.isNotEmpty) ...[
                                        const SizedBox(height: 8),
                                        ...vo.items.map((it) {
                                          return InkWell(
                                            onTap: it.productSlug != null && it.productSlug!.isNotEmpty
                                                ? () => context.push('/products/${it.productSlug}')
                                                : null,
                                            child: Padding(
                                              padding: const EdgeInsets.symmetric(vertical: 2),
                                              child: Row(
                                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                                children: [
                                                  Expanded(
                                                    child: Text(
                                                      '${it.productName}${it.variantName != null && it.variantName!.isNotEmpty ? ' (${it.variantName})' : ''} × ${it.quantity}',
                                                      maxLines: 1,
                                                      overflow: TextOverflow.ellipsis,
                                                      style: TextStyle(
                                                        fontSize: 12,
                                                        color: it.productSlug != null
                                                            ? RiyanshTheme.forestGreen
                                                            : RiyanshTheme.textPrimary,
                                                        fontWeight: FontWeight.w500,
                                                      ),
                                                    ),
                                                  ),
                                                  const SizedBox(width: 8),
                                                  Text(
                                                    RiyanshTheme.formatInr(it.lineTotal),
                                                    style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600),
                                                  ),
                                                ],
                                              ),
                                            ),
                                          );
                                        }),
                                      ],
                                      if (vo.trackingNumber != null && vo.trackingNumber!.isNotEmpty) ...[
                                        const SizedBox(height: 6),
                                        Text(
                                          'Courier: ${vo.courierName ?? 'Standard'} • AWB: ${vo.trackingNumber}',
                                          style: const TextStyle(fontSize: 11, color: RiyanshTheme.textSecondary),
                                        ),
                                      ],
                                      if (canReturn)
                                        Align(
                                          alignment: Alignment.centerRight,
                                          child: TextButton(
                                            onPressed: () => _requestReturnDialog(vo.id),
                                            child: const Text('Return / Replace'),
                                          ),
                                        ),
                                    ],
                                  ),
                                ),
                              );
                            }),
                            Wrap(
                              spacing: 8,
                              runSpacing: 6,
                              alignment: WrapAlignment.end,
                              children: [
                                ElevatedButton.icon(
                                  onPressed: reordering ? null : () => _handleReorder(ord.id),
                                  icon: reordering
                                      ? const SizedBox(
                                          width: 14,
                                          height: 14,
                                          child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                                        )
                                      : const Icon(Icons.replay_rounded, size: 16),
                                  label: Text(reordering ? 'Adding...' : 'Buy Again'),
                                ),
                                OutlinedButton.icon(
                                  onPressed: () => context.go('/track-order'),
                                  icon: const Icon(Icons.local_shipping_outlined, size: 16),
                                  label: const Text('Track'),
                                ),
                                if (ord.invoices.isNotEmpty)
                                  OutlinedButton.icon(
                                    onPressed: () => showOrderInvoiceSheet(
                                      context,
                                      order: ord,
                                      invoice: ord.invoices.first,
                                    ),
                                    icon: const Icon(Icons.receipt_long_rounded, size: 16),
                                    label: const Text('Tax Invoice'),
                                  ),
                                if (canCancel)
                                  TextButton(
                                    onPressed: () => vm.cancelOrder(ord.id),
                                    child: const Text('Cancel', style: TextStyle(color: RiyanshTheme.danger)),
                                  ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    );
                  }),
                const SizedBox(height: 12),
                Card(
                  margin: const EdgeInsets.only(bottom: 8),
                  child: ListTile(
                    leading: const ThemePngIcon('wishlist-active', size: 26, radius: 7),
                    title: Text(
                      'Curated Wishlist (${appState.wishlistCount} saved)',
                      style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
                    ),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () => context.push('/wishlist'),
                  ),
                ),
                _infoTile('How Buying & Selling Works', '/how-it-works', 'guide'),
                _infoTile('FAQs & Support Desk', '/help-desk', 'support'),
                _infoTile('Privacy Policy (DPDP 2023)', '/pages/privacy-policy', 'logs'),
                const SizedBox(height: 12),
                Card(
                  margin: const EdgeInsets.only(bottom: 10),
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('Profile & Account Security', style: RiyanshTheme.serifHeading(16)),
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
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton(
                        onPressed: () => appState.logout(allDevices: false),
                        child: const Text('Sign Out'),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: OutlinedButton(
                        onPressed: () => appState.logout(allDevices: true),
                        child: const Text('Sign Out All Devices'),
                      ),
                    ),
                  ],
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  Widget _infoTile(String title, String route, String iconPng) {
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        leading: ThemePngIcon(iconPng, size: 28),
        title: Text(title, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
        trailing: const Icon(Icons.chevron_right),
        onTap: () => context.push(route),
      ),
    );
  }
}
