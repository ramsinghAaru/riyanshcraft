import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../../config/app_config.dart';
import '../../../../domain/models/marketplace_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/status_chip.dart';

class ProductDetailScreen extends StatefulWidget {
  const ProductDetailScreen({super.key, required this.slug});

  final String slug;

  @override
  State<ProductDetailScreen> createState() => _ProductDetailScreenState();
}

class _ProductDetailScreenState extends State<ProductDetailScreen> {
  ProductItem? _product;
  bool _loading = true;
  String? _error;
  int? _selectedVariantId;
  int _qty = 1;
  bool _adding = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_loading && _product == null && _error == null) {
      _load();
    }
  }

  Future<void> _load() async {
    try {
      final prod = await AppScope.of(context).marketplaceRepo.fetchProductDetail(widget.slug);
      setState(() {
        _product = prod;
        if (prod.variants.isNotEmpty) {
          _selectedVariantId = prod.variants.first.id;
        }
        _loading = false;
      });
    } catch (e) {
      setState(() {
        _error = e.toString();
        _loading = false;
      });
    }
  }

  Future<void> _addToBag({required bool goToCart}) async {
    final appState = AppScope.of(context);
    if (appState.user == null) {
      context.push('/login');
      return;
    }
    setState(() => _adding = true);
    try {
      final cart = await appState.customerRepo.addToCart(
        productId: _product!.id,
        variantId: _selectedVariantId,
        quantity: _qty,
      );
      appState.setCart(cart);
      if (mounted) {
        showAppSnack(context, 'Added to bag.');
        if (goToCart) context.go('/cart');
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _adding = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final platform = AppScope.of(context).platform;
    return Scaffold(
      appBar: AppBar(title: Text(_product?.name ?? 'Craft Details')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null || _product == null
              ? Center(child: Text(_error ?? 'Product unavailable'))
              : ListView(
                  padding: const EdgeInsets.all(16),
                  children: [
                    ClipRRect(
                      borderRadius: BorderRadius.circular(16),
                      child: AspectRatio(
                        aspectRatio: 1.15,
                        child: _product!.images.isNotEmpty
                            ? Image.network(
                                AppConfig.resolveMediaUrl(_product!.images.first),
                                fit: BoxFit.cover,
                                errorBuilder: (_, __, ___) => Container(
                                  color: RiyanshTheme.warmSurface,
                                  alignment: Alignment.center,
                                  child: Image.asset('assets/images/riyansh-logo.png', width: 90),
                                ),
                              )
                            : Container(
                                color: RiyanshTheme.warmSurface,
                                alignment: Alignment.center,
                                child: Image.asset('assets/images/riyansh-logo.png', width: 90),
                              ),
                      ),
                    ),
                    const SizedBox(height: 16),
                    Wrap(
                      spacing: 8,
                      runSpacing: 6,
                      children: [
                        if (_product!.shop?.name != null)
                          StatusChip(label: _product!.shop!.name),
                        StatusChip(
                          label: 'Origin: ${_product!.countryOfOrigin}',
                          background: RiyanshTheme.peachPill,
                          foreground: RiyanshTheme.terracotta,
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    Text(
                      _product!.name,
                      style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w700),
                    ),
                    const SizedBox(height: 6),
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.baseline,
                      textBaseline: TextBaseline.alphabetic,
                      children: [
                        Text(
                          RiyanshTheme.formatInr(_product!.displayPrice),
                          style: const TextStyle(
                            fontSize: 24,
                            fontWeight: FontWeight.w700,
                            color: RiyanshTheme.forestGreen,
                          ),
                        ),
                        if (_product!.displayMrp > _product!.displayPrice) ...[
                          const SizedBox(width: 10),
                          Text(
                            'M.R.P. ${RiyanshTheme.formatInr(_product!.displayMrp)}',
                            style: const TextStyle(
                              fontSize: 13,
                              color: RiyanshTheme.textMuted,
                              decoration: TextDecoration.lineThrough,
                            ),
                          ),
                        ],
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text(
                      platform.includeShippingInWebsitePrice
                          ? 'Inclusive of all taxes (GST) • Free Checkout Shipping (₹0.00)'
                          : 'Inclusive of all taxes (GST) • Standard Shipping ₹${platform.standardShippingFee.toStringAsFixed(0)}',
                      style: const TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary),
                    ),
                    if (_product!.effectivePrepaidDiscountPercent > 0) ...[
                      const SizedBox(height: 8),
                      Container(
                        padding: const EdgeInsets.all(10),
                        decoration: BoxDecoration(
                          color: const Color(0xA6CEE9D9),
                          borderRadius: BorderRadius.circular(10),
                        ),
                        child: Text(
                          'Pay Online (UPI / Cards / NetBanking) & save ${_product!.effectivePrepaidDiscountPercent.toStringAsFixed(0)}%: ${RiyanshTheme.formatInr(_product!.onlineNetPrice)}',
                          style: const TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                            color: RiyanshTheme.forestGreen,
                          ),
                        ),
                      ),
                    ],
                    if (_product!.variants.isNotEmpty) ...[
                      const SizedBox(height: 16),
                      const Text('Select Finish / Variant', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 8,
                        children: _product!.variants.map((v) {
                          final selected = _selectedVariantId == v.id;
                          return ChoiceChip(
                            label: Text(v.name),
                            selected: selected,
                            onSelected: (_) => setState(() => _selectedVariantId = v.id),
                          );
                        }).toList(),
                      ),
                    ],
                    const SizedBox(height: 16),
                    if (_product!.shortDescription != null && _product!.shortDescription!.isNotEmpty)
                      Text(
                        _product!.shortDescription!.replaceAll(RegExp(r'<[^>]*>'), ' '),
                        style: const TextStyle(fontSize: 14, color: RiyanshTheme.textSecondary, height: 1.45),
                      ),
                    const SizedBox(height: 16),
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const Text('Marketplace Assurances', style: TextStyle(fontWeight: FontWeight.w700)),
                            const SizedBox(height: 8),
                            Text('• Replacement Window: ${_product!.returnDays} days for transit damage or defects'),
                            Text('• Parcel Weight Standard: ${((_product!.packageWeightGrams ?? _product!.weightGrams) / 1000).toStringAsFixed(2)} kg (Max ${platform.maxVendorProductWeightKg.toStringAsFixed(0)} kg)'),
                            Text('• SKU: ${_product!.sku} • Stock: ${_product!.stockQuantity}'),
                          ],
                        ),
                      ),
                    ),
                    const SizedBox(height: 16),
                    Row(
                      children: [
                        IconButton(
                          onPressed: _qty > 1 ? () => setState(() => _qty--) : null,
                          icon: const Icon(Icons.remove_circle_outline),
                        ),
                        Text('$_qty', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                        IconButton(
                          onPressed: _qty < _product!.stockQuantity ? () => setState(() => _qty++) : null,
                          icon: const Icon(Icons.add_circle_outline),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: OutlinedButton(
                            onPressed: _adding || _product!.stockQuantity <= 0 ? null : () => _addToBag(goToCart: false),
                            child: const Text('Add to Bag'),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: ElevatedButton(
                            onPressed: _adding || _product!.stockQuantity <= 0 ? null : () => _addToBag(goToCart: true),
                            child: const Text('Buy Now'),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
    );
  }
}
