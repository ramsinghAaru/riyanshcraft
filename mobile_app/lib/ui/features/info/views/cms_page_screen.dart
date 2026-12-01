import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../../domain/models/marketplace_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/status_chip.dart';

class CmsPageScreen extends StatefulWidget {
  const CmsPageScreen({super.key, required this.slug});

  final String slug;

  @override
  State<CmsPageScreen> createState() => _CmsPageScreenState();
}

class _CmsPageScreenState extends State<CmsPageScreen> {
  CmsBlockItem? _page;
  List<CmsBlockItem> _faqs = const [];
  bool _loading = true;
  String _roleFilter = 'all';

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_loading) _load();
  }

  Future<void> _load() async {
    try {
      final res = await AppScope.of(context).marketplaceRepo.fetchCmsPage(widget.slug);
      setState(() {
        _page = res.page;
        _faqs = res.faqs;
        _loading = false;
      });
    } catch (_) {
      setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final platform = AppScope.of(context).platform;
    final isHow = widget.slug == 'how-it-works';

    return Scaffold(
      appBar: AppBar(title: Text(_page?.title ?? 'RIYANSH LIVING Guide')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (_page != null) ...[
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(18),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          if (_page!.subtitle != null)
                            Padding(
                              padding: const EdgeInsets.only(bottom: 8),
                              child: StatusChip(label: _page!.subtitle!),
                            ),
                          Text(
                            _page!.title,
                            style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700),
                          ),
                          const SizedBox(height: 12),
                          Text(
                            _page!.content,
                            style: const TextStyle(
                              fontSize: 13.5,
                              height: 1.5,
                              color: RiyanshTheme.textSecondary,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ] else
                  const Card(
                    child: Padding(
                      padding: EdgeInsets.all(18),
                      child: Text('Policy document unavailable offline. Please check your connection.'),
                    ),
                  ),

                if (isHow) ...[
                  const SizedBox(height: 16),
                  Wrap(
                    spacing: 8,
                    children: [
                      ChoiceChip(
                        label: const Text('All'),
                        selected: _roleFilter == 'all',
                        onSelected: (_) => setState(() => _roleFilter = 'all'),
                      ),
                      ChoiceChip(
                        label: const Text('Customer Process'),
                        selected: _roleFilter == 'customer',
                        onSelected: (_) => setState(() => _roleFilter = 'customer'),
                      ),
                      ChoiceChip(
                        label: const Text('Vendor Process'),
                        selected: _roleFilter == 'vendor',
                        onSelected: (_) => setState(() => _roleFilter = 'vendor'),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  if (_roleFilter == 'all' || _roleFilter == 'customer')
                    _processCard(
                      title: 'Customer Registration & Buying',
                      badge: 'FREE ₹0 CHECKOUT SHIPPING • ₹${platform.referralBonusAmount.toStringAsFixed(0)} REFERRAL',
                      steps: [
                        '1. Register (/register/customer) with 18+ DOB, mobile, optional PIN & Referral Code (instant ₹${platform.referralBonusAmount.toStringAsFixed(0)} Store Wallet credit).',
                        '2. Browse crafts priced cleanly ≤ Regular MRP with built-in shipping & commission (Free ₹0.00 checkout shipping).',
                        '3. Checkout via encrypted UPI/Card/NetBanking (${platform.onlinePaymentDiscountPercent.toStringAsFixed(0)}% online prepaid discount) or COD + Store Wallet.',
                        '4. Track 6 dispatch steps live & request 7-day replacements anytime.',
                      ],
                      ctaLabel: 'Customer Sign Up →',
                      onCta: () => context.push('/register/customer'),
                    ),
                  if (_roleFilter == 'all' || _roleFilter == 'vendor') ...[
                    const SizedBox(height: 12),
                    _processCard(
                      title: 'Vendor Registration & Selling',
                      badge: '₹0 SUBSCRIPTION • MAX ${platform.maxVendorProductWeightKg.toStringAsFixed(0)} KG • ₹${platform.returnFixedPayoutDeduction.toStringAsFixed(0)} RETURN',
                      steps: [
                        '1. Submit Studio Details, 18+ DOB, Workshop PIN & KYC proof (PAN / GST / Aadhaar) at Vendor Sign Up.',
                        '2. Instant registration (no email OTP required); Super Admin approves KYC free of monthly fees.',
                        '3. Upload crafts up to ${platform.maxVendorProductWeightKg.toStringAsFixed(0)} kg. Enter MRP & Selling Price (Website Sale Price = Selling Price + ₹${platform.standardShippingFee.toStringAsFixed(0)} Shipping + Commission ≤ MRP); you view Selling Price & net Bank Transfer Amount.',
                        '4. Mark Ready to Pick & print 4×6 labels; post-dispatch customer returns deduct fixed ₹${platform.returnFixedPayoutDeduction.toStringAsFixed(0)}.',
                      ],
                      ctaLabel: 'Vendor Sign Up →',
                      onCta: () => context.push('/register/vendor'),
                    ),
                  ],
                ],

                if (_faqs.isNotEmpty) ...[
                  const SizedBox(height: 16),
                  const Text('Frequently Asked Questions', style: TextStyle(fontSize: 17, fontWeight: FontWeight.w700)),
                  const SizedBox(height: 8),
                  ..._faqs.map((f) => Card(
                        margin: const EdgeInsets.only(bottom: 8),
                        child: ExpansionTile(
                          title: Text(f.title, style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600)),
                          children: [
                            Padding(
                              padding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
                              child: Text(f.content, style: const TextStyle(fontSize: 12.5, color: RiyanshTheme.textSecondary)),
                            ),
                          ],
                        ),
                      )),
                ],
              ],
            ),
    );
  }

  Widget _processCard({
    required String title,
    required String badge,
    required List<String> steps,
    required String ctaLabel,
    required VoidCallback onCta,
  }) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            StatusChip(label: badge, background: RiyanshTheme.peachPill, foreground: RiyanshTheme.terracotta),
            const SizedBox(height: 8),
            Text(title, style: const TextStyle(fontSize: 17, fontWeight: FontWeight.w700)),
            const SizedBox(height: 10),
            ...steps.map((s) => Padding(
                  padding: const EdgeInsets.only(bottom: 6),
                  child: Text(s, style: const TextStyle(fontSize: 12.5, height: 1.4, color: RiyanshTheme.textSecondary)),
                )),
            const SizedBox(height: 8),
            ElevatedButton(onPressed: onCta, child: Text(ctaLabel)),
          ],
        ),
      ),
    );
  }
}
