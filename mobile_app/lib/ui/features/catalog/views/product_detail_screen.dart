import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../../config/app_config.dart';
import '../../../../domain/models/marketplace_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/product_card.dart';
import '../../../core/widgets/status_chip.dart';

class ProductDetailScreen extends StatefulWidget {
  const ProductDetailScreen({super.key, required this.slug});

  final String slug;

  @override
  State<ProductDetailScreen> createState() => _ProductDetailScreenState();
}

class _ProductDetailScreenState extends State<ProductDetailScreen> {
  ProductItem? _product;
  List<ProductItem> _relatedProducts = const [];
  bool _loading = true;
  String? _error;
  int? _selectedVariantId;
  int _activeImageIndex = 0;
  int _qty = 1;
  bool _adding = false;
  late final PageController _galleryController;

  @override
  void initState() {
    super.initState();
    _galleryController = PageController();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_loading && _product == null && _error == null) {
      _load();
    }
  }

  @override
  void dispose() {
    _galleryController.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final bundle = await AppScope.of(context).marketplaceRepo.fetchProductDetailBundle(widget.slug);
      final prod = bundle.product;
      setState(() {
        _product = prod;
        _relatedProducts = bundle.relatedProducts;
        _activeImageIndex = 0;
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

  Future<void> _addRelatedToBag(ProductItem item, {bool buyNow = false}) async {
    final appState = AppScope.of(context);
    if (appState.user == null) {
      context.push('/login');
      return;
    }
    try {
      final cart = await appState.customerRepo.addToCart(productId: item.id, quantity: 1);
      appState.setCart(cart);
      if (!mounted) return;
      showAppSnack(context, '${item.name} added to bag.');
      if (buyNow) context.go('/cart');
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _toggleWishlist(int productId) async {
    final appState = AppScope.of(context);
    if (appState.user == null) {
      context.push('/login');
      return;
    }
    try {
      final added = await appState.toggleWishlist(productId);
      if (!mounted || added == null) return;
      showAppSnack(context, added ? 'Saved to wishlist.' : 'Removed from wishlist.');
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  double _effectiveUnitPrice(ProductItem product) {
    if (_selectedVariantId == null) return product.displayPrice;
    for (final v in product.variants) {
      if (v.id == _selectedVariantId) {
        return (product.displayPrice + v.priceAdjustment).clamp(1.0, double.infinity);
      }
    }
    return product.displayPrice;
  }

  @override
  Widget build(BuildContext context) {
    final appState = AppScope.of(context);
    final platform = appState.platform;
    final product = _product;

    final discountPct = (product != null && product.displayMrp > product.displayPrice)
        ? (((product.displayMrp - product.displayPrice) / product.displayMrp) * 100).round()
        : 0;

    return Scaffold(
      appBar: AppBar(
        title: Text(product?.name ?? 'Craft Details'),
        actions: [
          if (product != null)
            IconButton(
              tooltip: 'Save to Wishlist',
              onPressed: () => _toggleWishlist(product.id),
              icon: Icon(
                appState.isWishlisted(product.id) ? Icons.favorite_rounded : Icons.favorite_border_rounded,
                color: appState.isWishlisted(product.id) ? RiyanshTheme.danger : RiyanshTheme.textPrimary,
              ),
            ),
          IconButton(
            tooltip: 'Shopping Bag',
            onPressed: () => context.go('/cart'),
            icon: Badge.count(
              count: appState.cartCount,
              isLabelVisible: appState.cartCount > 0,
              backgroundColor: RiyanshTheme.terracottaClay,
              child: const Icon(Icons.shopping_bag_outlined),
            ),
          ),
        ],
      ),
      bottomNavigationBar: product == null
          ? null
          : SafeArea(
              child: Container(
                padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
                decoration: const BoxDecoration(
                  color: Colors.white,
                  border: Border(top: BorderSide(color: RiyanshTheme.linenBorder)),
                ),
                child: Row(
                  children: [
                    Container(
                      decoration: BoxDecoration(
                        color: RiyanshTheme.warmSurface,
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: RiyanshTheme.linenBorder),
                      ),
                      child: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          IconButton(
                            visualDensity: VisualDensity.compact,
                            onPressed: _qty > 1 ? () => setState(() => _qty--) : null,
                            icon: const Icon(Icons.remove, size: 18),
                          ),
                          Text('$_qty', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
                          IconButton(
                            visualDensity: VisualDensity.compact,
                            onPressed: _qty < product.stockQuantity ? () => setState(() => _qty++) : null,
                            icon: const Icon(Icons.add, size: 18),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      flex: 2,
                      child: OutlinedButton(
                        style: OutlinedButton.styleFrom(
                          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 12),
                        ),
                        onPressed: _adding || product.stockQuantity <= 0 ? null : () => _addToBag(goToCart: false),
                        child: const Text('Add to Bag', maxLines: 1, overflow: TextOverflow.ellipsis),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      flex: 3,
                      child: ElevatedButton(
                        style: ElevatedButton.styleFrom(
                          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                        ),
                        onPressed: _adding || product.stockQuantity <= 0 ? null : () => _addToBag(goToCart: true),
                        child: Text(
                          product.stockQuantity <= 0
                              ? 'Out of Stock'
                              : 'Buy Now • ${RiyanshTheme.formatInr(_effectiveUnitPrice(product) * _qty)}',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
            ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null || product == null
              ? Center(child: Text(_error ?? 'Product unavailable'))
              : ListView(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
                  children: [
                    Text(
                      'STUDIO SHOWCASE • ${(product.category?.name ?? 'ARTISAN SERIES').toUpperCase()}',
                      style: const TextStyle(
                        fontSize: 10.5,
                        letterSpacing: 1.0,
                        fontWeight: FontWeight.w700,
                        color: RiyanshTheme.terracottaClay,
                      ),
                    ),
                    const SizedBox(height: 10),

                    // Multi-image swipeable gallery
                    ClipRRect(
                      borderRadius: BorderRadius.circular(18),
                      child: Stack(
                        children: [
                          AspectRatio(
                            aspectRatio: 1.05,
                            child: product.images.isNotEmpty
                                ? PageView.builder(
                                    controller: _galleryController,
                                    itemCount: product.images.length,
                                    onPageChanged: (i) => setState(() => _activeImageIndex = i),
                                    itemBuilder: (_, idx) => Image.network(
                                      AppConfig.resolveMediaUrl(product.images[idx]),
                                      fit: BoxFit.cover,
                                      errorBuilder: (_, __, ___) => _imageFallback(),
                                    ),
                                  )
                                : _imageFallback(),
                          ),
                          Positioned(
                            top: 10,
                            left: 10,
                            child: StatusChip(
                              label: 'Origin: ${product.countryOfOrigin}',
                              background: RiyanshTheme.forestGreen,
                              foreground: Colors.white,
                            ),
                          ),
                          if (product.images.length > 1)
                            Positioned(
                              bottom: 10,
                              right: 10,
                              child: Container(
                                padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                                decoration: BoxDecoration(
                                  color: Colors.black.withValues(alpha: 0.68),
                                  borderRadius: BorderRadius.circular(999),
                                ),
                                child: Text(
                                  '${_activeImageIndex + 1} / ${product.images.length}',
                                  style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w600),
                                ),
                              ),
                            ),
                        ],
                      ),
                    ),
                    if (product.images.length > 1) ...[
                      const SizedBox(height: 10),
                      SizedBox(
                        height: 58,
                        child: ListView.separated(
                          scrollDirection: Axis.horizontal,
                          itemCount: product.images.length,
                          separatorBuilder: (_, __) => const SizedBox(width: 8),
                          itemBuilder: (_, idx) {
                            final active = idx == _activeImageIndex;
                            return GestureDetector(
                              onTap: () {
                                setState(() => _activeImageIndex = idx);
                                _galleryController.animateToPage(
                                  idx,
                                  duration: const Duration(milliseconds: 240),
                                  curve: Curves.easeOut,
                                );
                              },
                              child: Container(
                                width: 58,
                                decoration: BoxDecoration(
                                  borderRadius: BorderRadius.circular(10),
                                  border: Border.all(
                                    color: active ? RiyanshTheme.woodMedium : RiyanshTheme.linenBorder,
                                    width: active ? 2 : 1,
                                  ),
                                ),
                                clipBehavior: Clip.antiAlias,
                                child: Image.network(
                                  AppConfig.resolveMediaUrl(product.images[idx]),
                                  fit: BoxFit.cover,
                                  errorBuilder: (_, __, ___) => _imageFallback(),
                                ),
                              ),
                            );
                          },
                        ),
                      ),
                    ],
                    const SizedBox(height: 14),
                    if (product.shop?.name != null)
                      Wrap(
                        spacing: 8,
                        runSpacing: 6,
                        children: [
                          StatusChip(label: product.shop!.name),
                          StatusChip(
                            label: product.stockQuantity > 0 ? 'In Stock (${product.stockQuantity})' : 'Out of Stock',
                            background: product.stockQuantity > 0 ? RiyanshTheme.mintPill : const Color(0xFFFFDAD6),
                            foreground: product.stockQuantity > 0 ? RiyanshTheme.forestGreen : RiyanshTheme.danger,
                          ),
                        ],
                      ),
                    const SizedBox(height: 8),
                    Text(
                      product.name,
                      style: RiyanshTheme.serifHeading(24),
                    ),
                    const SizedBox(height: 8),
                    Wrap(
                      spacing: 8,
                      runSpacing: 6,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        Text(
                          RiyanshTheme.formatInr(_effectiveUnitPrice(product)),
                          style: const TextStyle(
                            fontSize: 24,
                            fontWeight: FontWeight.w700,
                            color: RiyanshTheme.forestGreen,
                          ),
                        ),
                        if (product.displayMrp > product.displayPrice)
                          Text(
                            'M.R.P. ${RiyanshTheme.formatInr(product.displayMrp)}',
                            style: const TextStyle(
                              fontSize: 13,
                              color: RiyanshTheme.textMuted,
                              decoration: TextDecoration.lineThrough,
                            ),
                          ),
                        if (discountPct > 0)
                          StatusChip(
                            label: '$discountPct% OFF',
                            background: RiyanshTheme.peachPill,
                            foreground: RiyanshTheme.terracottaClay,
                          ),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Text(
                      platform.includeShippingInWebsitePrice
                          ? 'Free India Shipping (₹0.00 Checkout) • Inclusive of GST'
                          : 'Standard Shipping ₹${platform.standardShippingFee.toStringAsFixed(0)} • Inclusive of GST',
                      style: const TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary),
                    ),
                    if (product.effectivePrepaidDiscountPercent > 0) ...[
                      const SizedBox(height: 10),
                      Container(
                        padding: const EdgeInsets.all(11),
                        decoration: BoxDecoration(
                          color: const Color(0xA6C6ECD2),
                          borderRadius: BorderRadius.circular(12),
                        ),
                        child: Text(
                          'Pay Online (UPI / Cards / NetBanking) & save ${product.effectivePrepaidDiscountPercent.toStringAsFixed(0)}%: ${RiyanshTheme.formatInr(product.onlineNetPrice)}',
                          style: const TextStyle(
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                            color: RiyanshTheme.forestGreen,
                          ),
                        ),
                      ),
                    ],
                    if (product.variants.isNotEmpty) ...[
                      const SizedBox(height: 16),
                      const Text(
                        'FINISH / VARIANT SELECTION',
                        style: TextStyle(fontSize: 11, letterSpacing: 0.8, fontWeight: FontWeight.w700, color: RiyanshTheme.textSecondary),
                      ),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 8,
                        runSpacing: 6,
                        children: product.variants.map((v) {
                          final selected = _selectedVariantId == v.id;
                          return ChoiceChip(
                            label: Text(
                              v.priceAdjustment == 0
                                  ? v.name
                                  : '${v.name} (${v.priceAdjustment > 0 ? '+' : ''}${RiyanshTheme.formatInr(v.priceAdjustment)})',
                              style: TextStyle(
                                color: selected ? Colors.white : RiyanshTheme.textPrimary,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                            selected: selected,
                            selectedColor: RiyanshTheme.forestAccent,
                            backgroundColor: RiyanshTheme.warmSurface,
                            onSelected: (_) => setState(() => _selectedVariantId = v.id),
                          );
                        }).toList(),
                      ),
                    ],
                    if (product.shortDescription != null && product.shortDescription!.isNotEmpty) ...[
                      const SizedBox(height: 16),
                      Text(
                        product.shortDescription!.replaceAll(RegExp(r'<[^>]*>'), ' '),
                        style: const TextStyle(fontSize: 14, color: RiyanshTheme.textSecondary, height: 1.5),
                      ),
                    ],
                    const SizedBox(height: 18),
                    Text('Craft Integrity', style: RiyanshTheme.serifHeading(18)),
                    const SizedBox(height: 10),
                    GridView.count(
                      shrinkWrap: true,
                      physics: const NeverScrollableScrollPhysics(),
                      crossAxisCount: 2,
                      crossAxisSpacing: 10,
                      mainAxisSpacing: 10,
                      childAspectRatio: 1.65,
                      children: [
                        _integrityTile(Icons.auto_awesome_outlined, 'Artisan Finish', 'Handcrafted studio piece (${product.countryOfOrigin})'),
                        _integrityTile(Icons.assignment_return_outlined, '${product.returnDays}-Day Replacement', 'Protected against transit damage or defects'),
                        _integrityTile(Icons.scale_outlined, 'Parcel Weight', '${((product.packageWeightGrams ?? product.weightGrams) / 1000).toStringAsFixed(2)} kg (Max ${platform.maxVendorProductWeightKg.toStringAsFixed(0)} kg)'),
                        _integrityTile(Icons.verified_user_outlined, 'Verified Studio', 'SKU ${product.sku} • KYC-vetted atelier'),
                      ],
                    ),
                    if (_relatedProducts.isNotEmpty) ...[
                      const SizedBox(height: 24),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                const Text(
                                  'CURATED PAIRINGS',
                                  style: TextStyle(fontSize: 10, fontWeight: FontWeight.w700, letterSpacing: 1.0, color: RiyanshTheme.terracottaClay),
                                ),
                                Text(
                                  'Complete the Sanctuary',
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: RiyanshTheme.serifHeading(19),
                                ),
                              ],
                            ),
                          ),
                          if (product.category?.slug != null)
                            TextButton(
                              onPressed: () => context.go('/catalog?category=${product.category!.slug}'),
                              child: const Text('See All →'),
                            ),
                        ],
                      ),
                      const SizedBox(height: 8),
                      SizedBox(
                        height: 292,
                        child: ListView.separated(
                          scrollDirection: Axis.horizontal,
                          itemCount: _relatedProducts.length,
                          separatorBuilder: (_, __) => const SizedBox(width: 10),
                          itemBuilder: (_, idx) {
                            final rp = _relatedProducts[idx];
                            return SizedBox(
                              width: 174,
                              child: ProductCard(
                                product: rp,
                                onTap: () => context.push('/products/${rp.slug}'),
                                onAddToBag: () => _addRelatedToBag(rp),
                                onBuyNow: () => _addRelatedToBag(rp, buyNow: true),
                                isWishlisted: appState.isWishlisted(rp.id),
                                onToggleWishlist: () => _toggleWishlist(rp.id),
                              ),
                            );
                          },
                        ),
                      ),
                    ],
                  ],
                ),
    );
  }

  Widget _imageFallback() {
    return Container(
      color: RiyanshTheme.warmSurface,
      alignment: Alignment.center,
      child: Image.asset('assets/images/riyansh-logo.png', width: 90),
    );
  }

  Widget _integrityTile(IconData icon, String title, String subtitle) {
    return Container(
      padding: const EdgeInsets.all(11),
      decoration: BoxDecoration(
        color: RiyanshTheme.warmSurface,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: RiyanshTheme.linenBorder),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Icon(icon, size: 18, color: RiyanshTheme.woodMedium),
          const SizedBox(height: 5),
          Text(title, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
          const SizedBox(height: 2),
          Text(subtitle, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 10.5, color: RiyanshTheme.textSecondary, height: 1.25)),
        ],
      ),
    );
  }
}
