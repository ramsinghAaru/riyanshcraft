import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../../config/app_config.dart';
import '../../../../domain/models/marketplace_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/product_card.dart';
import '../../../core/widgets/quantity_stepper.dart';
import '../../../core/widgets/status_chip.dart';
import '../../../core/widgets/theme_png_icon.dart';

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
  int? _viewedProductId;
  int _liveViewsCount = 0;
  int _liveLikesCount = 0;
  double _liveRatingAvg = 0.0;
  int _liveRatingCount = 0;
  List<ReviewItem> _reviews = const [];
  int _reviewRating = 5;
  final _reviewTitleCtrl = TextEditingController();
  final _reviewCommentCtrl = TextEditingController();
  bool _submittingReview = false;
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
    _reviewTitleCtrl.dispose();
    _reviewCommentCtrl.dispose();
    _galleryController.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final repo = AppScope.of(context).marketplaceRepo;
      final bundle = await repo.fetchProductDetailBundle(widget.slug);
      final prod = bundle.product;
      setState(() {
        _product = prod;
        _relatedProducts = bundle.relatedProducts;
        _activeImageIndex = 0;
        _liveViewsCount = prod.viewsCount;
        _liveLikesCount = prod.likesCount;
        _liveRatingAvg = prod.ratingAvg;
        _liveRatingCount = prod.ratingCount;
        _reviews = prod.reviews;
        if (prod.variants.isNotEmpty) {
          _selectedVariantId = prod.variants.first.id;
        }
        _loading = false;
      });
      if (_viewedProductId != prod.id) {
        _viewedProductId = prod.id;
        final updatedViews = await repo.recordProductView(prod.id);
        if (updatedViews != null && mounted) {
          setState(() => _liveViewsCount = updatedViews);
        }
      }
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
      if (_product != null && _product!.id == productId) {
        setState(() {
          _liveLikesCount = (_liveLikesCount + (added ? 1 : -1)).clamp(0, 1 << 30);
        });
      }
      showAppSnack(context, added ? 'Saved to wishlist.' : 'Removed from wishlist.');
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _submitReview() async {
    final appState = AppScope.of(context);
    if (appState.user == null) {
      context.push('/login');
      return;
    }
    if (_product == null) return;
    setState(() => _submittingReview = true);
    try {
      final res = await appState.customerRepo.submitProductReview(
        productId: _product!.id,
        rating: _reviewRating,
        title: _reviewTitleCtrl.text,
        comment: _reviewCommentCtrl.text,
      );
      _reviewTitleCtrl.clear();
      _reviewCommentCtrl.clear();
      if (mounted) {
        setState(() {
          _reviews = [res.review, ..._reviews.where((r) => r.id != res.review.id)];
          _liveRatingAvg = res.ratingAvg > 0 ? res.ratingAvg : _liveRatingAvg;
          _liveRatingCount = res.ratingCount > 0 ? res.ratingCount : _reviews.length;
        });
        showAppSnack(context, 'Thank you! Your review has been published.');
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _submittingReview = false);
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
              icon: ThemePngIcon(
                appState.isWishlisted(product.id) ? 'wishlist-active' : 'wishlist',
                size: 22,
              ),
            ),
          IconButton(
            tooltip: 'Shopping Bag',
            onPressed: () => context.go('/cart'),
            icon: Badge.count(
              count: appState.cartCount,
              isLabelVisible: appState.cartCount > 0,
              backgroundColor: RiyanshTheme.terracottaClay,
              child: const ThemePngIcon('bag', size: 22),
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
                    QuantityStepper(
                      quantity: _qty,
                      min: 1,
                      max: product.stockQuantity > 0 ? product.stockQuantity : 1,
                      onDecrement: _qty > 1 ? () => setState(() => _qty--) : null,
                      onIncrement: _qty < product.stockQuantity ? () => setState(() => _qty++) : null,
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
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                          decoration: BoxDecoration(
                            color: RiyanshTheme.forestGreen,
                            borderRadius: BorderRadius.circular(6),
                          ),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Text(
                                _liveRatingAvg.toStringAsFixed(1),
                                style: const TextStyle(color: Colors.white, fontSize: 11.5, fontWeight: FontWeight.w800),
                              ),
                              const SizedBox(width: 4),
                              const ThemePngIcon('star', size: 14, radius: 4),
                            ],
                          ),
                        ),
                        Text('$_liveRatingCount Ratings', style: const TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary)),
                        StatusChip(
                          leading: const ThemePngIcon('view', size: 14, radius: 4),
                          label: '$_liveViewsCount Views',
                        ),
                        InkWell(
                          borderRadius: BorderRadius.circular(999),
                          onTap: () => _toggleWishlist(product.id),
                          child: StatusChip(
                            leading: ThemePngIcon(
                              appState.isWishlisted(product.id) ? 'wishlist-active' : 'like',
                              size: 14,
                              radius: 4,
                            ),
                            label: '$_liveLikesCount Likes',
                            background: appState.isWishlisted(product.id) ? const Color(0xFFFFE4E6) : RiyanshTheme.warmSurface,
                            foreground: appState.isWishlisted(product.id) ? RiyanshTheme.danger : RiyanshTheme.woodDark,
                          ),
                        ),
                      ],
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
                    Builder(
                      builder: (_) {
                        final unitPrice = _effectiveUnitPrice(product);
                        final onlineSave = product.resolvedOnlineDiscountForPrice(unitPrice);
                        if (onlineSave <= 0) return const SizedBox.shrink();
                        final netPrice = (unitPrice - onlineSave).clamp(1.0, unitPrice);
                        return Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const SizedBox(height: 10),
                            Container(
                              padding: const EdgeInsets.all(11),
                              decoration: BoxDecoration(
                                color: const Color(0xA6C6ECD2),
                                borderRadius: BorderRadius.circular(12),
                              ),
                              child: Text(
                                'Pay Online Only & Save ${RiyanshTheme.formatInr(onlineSave)}: ${RiyanshTheme.formatInr(netPrice)} (on UPI / Cards)',
                                style: const TextStyle(
                                  fontSize: 12,
                                  fontWeight: FontWeight.w600,
                                  color: RiyanshTheme.forestGreen,
                                ),
                              ),
                            ),
                          ],
                        );
                      },
                    ),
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
                    const SizedBox(height: 20),
                    Text('Patron Reviews (${_reviews.length})', style: RiyanshTheme.serifHeading(18)),
                    const SizedBox(height: 8),
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const Text('Write a Product Review', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                            const SizedBox(height: 8),
                            Wrap(
                              spacing: 6,
                              children: [
                                for (final star in [5, 4, 3, 2, 1])
                                  ChoiceChip(
                                    visualDensity: VisualDensity.compact,
                                    label: Text('$star ★', style: const TextStyle(fontSize: 11)),
                                    selected: _reviewRating == star,
                                    selectedColor: RiyanshTheme.forestGreen,
                                    labelStyle: TextStyle(
                                      color: _reviewRating == star ? Colors.white : RiyanshTheme.textPrimary,
                                      fontWeight: FontWeight.w700,
                                    ),
                                    onSelected: (_) => setState(() => _reviewRating = star),
                                  ),
                              ],
                            ),
                            const SizedBox(height: 8),
                            TextField(
                              controller: _reviewTitleCtrl,
                              decoration: const InputDecoration(
                                isDense: true,
                                labelText: 'Headline (optional)',
                              ),
                            ),
                            const SizedBox(height: 8),
                            TextField(
                              controller: _reviewCommentCtrl,
                              maxLines: 2,
                              decoration: const InputDecoration(
                                isDense: true,
                                labelText: 'Share your experience...',
                              ),
                            ),
                            const SizedBox(height: 10),
                            Align(
                              alignment: Alignment.centerRight,
                              child: ElevatedButton(
                                onPressed: _submittingReview ? null : _submitReview,
                                child: Text(_submittingReview ? 'Submitting...' : 'Post Review'),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                    if (_reviews.isNotEmpty) ...[
                      const SizedBox(height: 10),
                      for (final rev in _reviews)
                        Card(
                          margin: const EdgeInsets.only(bottom: 8),
                          child: Padding(
                            padding: const EdgeInsets.all(12),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                  children: [
                                    Text(rev.userName, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                                    StatusChip(
                                      leading: const ThemePngIcon('star', size: 13, radius: 3),
                                      label: '${rev.rating} / 5',
                                    ),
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
                                    padding: const EdgeInsets.all(8),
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
                              ],
                            ),
                          ),
                        ),
                    ],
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
