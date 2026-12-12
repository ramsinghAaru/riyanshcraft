import 'dart:async';

import 'package:flutter/material.dart';

import '../../../../domain/models/marketplace_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/account_security_dialogs.dart';
import '../../../core/widgets/status_chip.dart';
import '../../../core/widgets/theme_png_icon.dart';
import '../view_models/vendor_view_model.dart';
import 'vendor_engagement_chart.dart';

class VendorStudioScreen extends StatefulWidget {
  const VendorStudioScreen({super.key});

  @override
  State<VendorStudioScreen> createState() => _VendorStudioScreenState();
}

class _VendorStudioScreenState extends State<VendorStudioScreen> {
  VendorViewModel? _vm;
  int _activeTab = 0; // 0 = Orders, 1 = Craft Catalog, 2 = Analytics & Reviews
  String _orderStageFilter = 'all';
  bool _liveSync = true;
  Timer? _liveTimer;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_vm == null) {
      final appState = AppScope.of(context);
      final isApproved = appState.user?.vendorProfile?.isApproved ?? false;
      _vm = VendorViewModel(vendorRepository: appState.vendorRepo)
        ..loadAll(isApproved: isApproved);
      _liveTimer = Timer.periodic(const Duration(seconds: 15), (_) {
        if (mounted && _liveSync) {
          _vm?.loadAnalytics();
        }
      });
    }
  }

  @override
  void dispose() {
    _liveTimer?.cancel();
    _vm?.dispose();
    super.dispose();
  }

  Future<void> _showReplyDialog(ReviewItem rev) async {
    final ctrl = TextEditingController(text: rev.vendorReply ?? '');
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Reply to Customer Review'),
        content: TextField(
          controller: ctrl,
          maxLines: 3,
          decoration: const InputDecoration(
            labelText: 'Artisan Reply *',
            hintText: 'Thank you for appreciating our craftsmanship...',
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Publish Reply')),
        ],
      ),
    );
    if (ok == true && mounted && ctrl.text.trim().isNotEmpty) {
      try {
        await _vm!.replyToReview(rev.id, ctrl.text.trim());
        if (mounted) showAppSnack(context, 'Artisan reply published.');
      } catch (e) {
        if (mounted) showAppSnack(context, e.toString(), isError: true);
      }
    }
    ctrl.dispose();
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
                            'After email verification, your shop unlocks product uploads once Super Admin approves your KYC registration (₹0 subscription fee).',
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
                const SizedBox(height: 10),
                Row(
                  children: [
                    _statCard('Views / Likes', '${vm.stats.totalViews} / ${vm.stats.totalLikes}', 'shops'),
                    const SizedBox(width: 10),
                    _statCard('Reviews (${vm.stats.totalReviews})', '${vm.stats.avgRating.toStringAsFixed(1)} ★', 'cms'),
                  ],
                ),
                const SizedBox(height: 16),

                // Studio Mode Switch (Orders vs Craft Catalog vs Live Graph & Reviews)
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    children: [
                      ChoiceChip(
                        label: Text(
                          'Orders (${vm.orders.length})',
                          style: TextStyle(
                            color: _activeTab == 0 ? Colors.white : RiyanshTheme.woodMedium,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        selected: _activeTab == 0,
                        selectedColor: RiyanshTheme.forestAccent,
                        backgroundColor: RiyanshTheme.warmSurface,
                        onSelected: (_) => setState(() => _activeTab = 0),
                      ),
                      const SizedBox(width: 8),
                      ChoiceChip(
                        label: Text(
                          'Craft Catalog (${vm.products.length})',
                          style: TextStyle(
                            color: _activeTab == 1 ? Colors.white : RiyanshTheme.woodMedium,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        selected: _activeTab == 1,
                        selectedColor: RiyanshTheme.forestAccent,
                        backgroundColor: RiyanshTheme.warmSurface,
                        onSelected: (_) => setState(() => _activeTab = 1),
                      ),
                      const SizedBox(width: 8),
                      ChoiceChip(
                        label: Text(
                          'Graph & Reviews (${vm.analytics?.reviews.length ?? vm.stats.totalReviews})',
                          style: TextStyle(
                            color: _activeTab == 2 ? Colors.white : RiyanshTheme.woodMedium,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        selected: _activeTab == 2,
                        selectedColor: RiyanshTheme.forestAccent,
                        backgroundColor: RiyanshTheme.warmSurface,
                        onSelected: (_) => setState(() => _activeTab = 2),
                      ),
                    ],
                  ),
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
                ] else if (_activeTab == 1) ...[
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
                            subtitle: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  'Stock ID: ${prod.sku}${prod.clientSku != null && prod.clientSku!.isNotEmpty ? ' • Client: ${prod.clientSku}' : ''} • Qty: ${prod.stockQuantity} • Website: ${RiyanshTheme.formatInr(prod.displayPrice)}',
                                  style: const TextStyle(fontSize: 12),
                                ),
                                const SizedBox(height: 4),
                                Wrap(
                                  spacing: 10,
                                  runSpacing: 4,
                                  crossAxisAlignment: WrapCrossAlignment.center,
                                  children: [
                                    Row(
                                      mainAxisSize: MainAxisSize.min,
                                      children: [
                                        const ThemePngIcon('view', size: 13, radius: 3),
                                        const SizedBox(width: 4),
                                        Text('${prod.viewsCount} Views', style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600)),
                                      ],
                                    ),
                                    Row(
                                      mainAxisSize: MainAxisSize.min,
                                      children: [
                                        const ThemePngIcon('like', size: 13, radius: 3),
                                        const SizedBox(width: 4),
                                        Text('${prod.likesCount} Likes', style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600)),
                                      ],
                                    ),
                                    Row(
                                      mainAxisSize: MainAxisSize.min,
                                      children: [
                                        const ThemePngIcon('star', size: 13, radius: 3),
                                        const SizedBox(width: 4),
                                        Text('${prod.ratingAvg.toStringAsFixed(1)} (${prod.ratingCount})', style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600)),
                                      ],
                                    ),
                                  ],
                                ),
                              ],
                            ),
                            trailing: StatusChip(label: prod.status),
                          ),
                        )),
                ] else ...[
                  VendorEngagementChart(
                    series: vm.engagementSeries,
                    topProducts: vm.analytics?.topProducts ?? const [],
                    days: vm.days,
                    onDaysChanged: (d) => vm.loadAnalytics(days: d),
                    liveEnabled: _liveSync,
                    onToggleLive: () => setState(() => _liveSync = !_liveSync),
                    onRefresh: () => vm.loadAnalytics(),
                  ),
                  const SizedBox(height: 14),
                  Text('Customer Reviews & Replies', style: RiyanshTheme.serifHeading(18)),
                  const SizedBox(height: 8),
                  if ((vm.analytics?.reviews ?? const []).isEmpty)
                    const Card(
                      child: Padding(
                        padding: EdgeInsets.all(18),
                        child: Text('No customer reviews yet. Product and shop reviews will appear here in real time.'),
                      ),
                    )
                  else
                    ...(vm.analytics?.reviews ?? const []).map((rev) => Card(
                          margin: const EdgeInsets.only(bottom: 10),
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
                                        '${rev.userName} • ${rev.productName ?? 'Atelier Storefront'}',
                                        maxLines: 1,
                                        overflow: TextOverflow.ellipsis,
                                        style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                                      ),
                                    ),
                                    StatusChip(label: '${rev.rating} ★'),
                                  ],
                                ),
                                if (rev.title != null && rev.title!.isNotEmpty) ...[
                                  const SizedBox(height: 4),
                                  Text(rev.title!, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5)),
                                ],
                                if (rev.comment != null && rev.comment!.isNotEmpty) ...[
                                  const SizedBox(height: 4),
                                  Text(rev.comment!, style: const TextStyle(fontSize: 12.5, color: RiyanshTheme.textSecondary)),
                                ],
                                if (rev.vendorReply != null && rev.vendorReply!.isNotEmpty) ...[
                                  const SizedBox(height: 8),
                                  Container(
                                    width: double.infinity,
                                    padding: const EdgeInsets.all(10),
                                    decoration: BoxDecoration(
                                      color: RiyanshTheme.creamSurface,
                                      borderRadius: BorderRadius.circular(8),
                                      border: Border.all(color: RiyanshTheme.linenBorder),
                                    ),
                                    child: Text(
                                      'Artisan Reply: ${rev.vendorReply}',
                                      style: const TextStyle(fontSize: 12, color: RiyanshTheme.forestGreen),
                                    ),
                                  ),
                                ],
                                const SizedBox(height: 8),
                                Align(
                                  alignment: Alignment.centerRight,
                                  child: OutlinedButton.icon(
                                    onPressed: () => _showReplyDialog(rev),
                                    icon: const Icon(Icons.reply_rounded, size: 15),
                                    label: Text(rev.vendorReply != null && rev.vendorReply!.isNotEmpty ? 'Edit Reply' : 'Reply'),
                                  ),
                                ),
                              ],
                            ),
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
