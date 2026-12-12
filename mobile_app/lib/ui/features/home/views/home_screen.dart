import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../../config/app_config.dart';
import '../../../../domain/models/marketplace_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/brand_app_bar.dart';
import '../../../core/widgets/product_card.dart';
import '../../../core/widgets/status_chip.dart';
import '../../../core/widgets/theme_png_icon.dart';
import '../view_models/home_view_model.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  HomeViewModel? _vm;
  final _searchController = TextEditingController();

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_vm == null) {
      final appState = AppScope.of(context);
      _vm = HomeViewModel(marketplaceRepository: appState.marketplaceRepo)
        ..load();
    }
  }

  @override
  void dispose() {
    _searchController.dispose();
    _vm?.dispose();
    super.dispose();
  }

  Future<void> _quickAdd(int productId, {bool buyNow = false}) async {
    final appState = AppScope.of(context);
    if (appState.user == null) {
      context.push('/login');
      return;
    }
    try {
      final cart = await appState.customerRepo.addToCart(productId: productId);
      appState.setCart(cart);
      if (!mounted) return;
      showAppSnack(context, 'Added to your atelier bag.');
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

  @override
  Widget build(BuildContext context) {
    final vm = _vm!;
    final appState = AppScope.of(context);
    final platform = appState.platform;
    return Scaffold(
      appBar: const BrandAppBar(),
      body: AnimatedBuilder(
        animation: vm,
        builder: (context, _) {
          if (vm.loading && vm.bundle == null) {
            return const Center(child: CircularProgressIndicator());
          }
          final bundle = vm.bundle;
          return RefreshIndicator(
            onRefresh: vm.load,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                // Search Strip matching Web Layout.jsx
                TextField(
                  controller: _searchController,
                  textInputAction: TextInputAction.search,
                  onSubmitted: (val) => context.go('/catalog?q=${Uri.encodeComponent(val.trim())}'),
                  decoration: InputDecoration(
                    hintText: platform.searchPlaceholder,
                    prefixIcon: const Padding(
                      padding: EdgeInsets.all(10),
                      child: ThemePngIcon('search', size: 20, radius: 5),
                    ),
                    suffixIcon: IconButton(
                      icon: const Icon(Icons.arrow_forward),
                      onPressed: () => context.go(
                        '/catalog?q=${Uri.encodeComponent(_searchController.text.trim())}',
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 16),

                // Editorial Hero matching Web HomePage.jsx
                Container(
                  padding: const EdgeInsets.all(20),
                  decoration: BoxDecoration(
                    gradient: const LinearGradient(
                      colors: [RiyanshTheme.ivory, RiyanshTheme.creamSurface, RiyanshTheme.sandSurface],
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                    ),
                    borderRadius: BorderRadius.circular(20),
                    border: Border.all(color: RiyanshTheme.linenBorder),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const StatusChip(
                        label: 'ETHICAL INDIAN WOODCRAFT & FIBER ARTS',
                        background: RiyanshTheme.peachPill,
                        foreground: RiyanshTheme.terracotta,
                      ),
                      const SizedBox(height: 12),
                      Text(
                        platform.homeHeroHeading,
                        style: RiyanshTheme.serifHeading(26, color: RiyanshTheme.textPrimary, height: 1.16),
                      ),
                      const SizedBox(height: 8),
                      const Text(
                        'Elevate your sanctuaries with heirloom teakwood vessels, carved walnut desk fixtures, and tactile bohemian macrame hangings crafted by verified Indian ateliers.',
                        style: TextStyle(fontSize: 13, color: RiyanshTheme.textSecondary, height: 1.45),
                      ),
                      const SizedBox(height: 14),
                      Wrap(
                        spacing: 10,
                        runSpacing: 8,
                        children: [
                          ElevatedButton.icon(
                            onPressed: () => context.go('/catalog'),
                            icon: const Icon(Icons.arrow_forward_rounded, size: 16),
                            label: const Text('Explore Collection'),
                          ),
                          OutlinedButton.icon(
                            onPressed: () => context.push('/shops'),
                            style: OutlinedButton.styleFrom(
                              foregroundColor: RiyanshTheme.terracotta,
                              side: const BorderSide(color: RiyanshTheme.terracotta),
                            ),
                            icon: const ThemePngIcon('shops', size: 18, radius: 4),
                            label: const Text('Explore Artisan Shops'),
                          ),
                        ],
                      ),
                      const Divider(height: 22),
                      Text(
                        '${platform.homeProvenanceTitle} • Independent Craft Studios Across India',
                        style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: RiyanshTheme.textSecondary),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                        decoration: BoxDecoration(
                          color: RiyanshTheme.warmSurface,
                          borderRadius: BorderRadius.circular(10),
                          border: Border.all(color: RiyanshTheme.linenBorder),
                        ),
                        child: const Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Icon(Icons.verified_outlined, size: 15, color: RiyanshTheme.forestAccent),
                            SizedBox(width: 6),
                            Flexible(
                              child: Text(
                                '100% Artisan Made',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: RiyanshTheme.textSecondary),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                        decoration: BoxDecoration(
                          color: RiyanshTheme.warmSurface,
                          borderRadius: BorderRadius.circular(10),
                          border: Border.all(color: RiyanshTheme.linenBorder),
                        ),
                        child: const Row(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Icon(Icons.park_outlined, size: 15, color: RiyanshTheme.woodMedium),
                            SizedBox(width: 6),
                            Flexible(
                              child: Text(
                                'Solid Sheesham Wood',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: RiyanshTheme.textSecondary),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 16),

                if (vm.error != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: Card(
                      color: const Color(0xFFFFDAD6),
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              vm.error!,
                              style: const TextStyle(color: RiyanshTheme.danger, height: 1.35),
                            ),
                            const SizedBox(height: 8),
                            OutlinedButton.icon(
                              onPressed: vm.loading ? null : vm.load,
                              icon: const Icon(Icons.refresh_rounded, size: 18),
                              label: const Text('Retry Connection'),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),

                // All Categories Horizontal Slider with Left/Right Arrows
                if (bundle != null) ...[
                  Builder(
                    builder: (context) {
                      final sliderCats = bundle.allCategories.isNotEmpty
                          ? bundle.allCategories
                          : bundle.categories;
                      if (sliderCats.isEmpty) return const SizedBox.shrink();
                      return _CategoryAllSlider(categories: sliderCats);
                    },
                  ),
                ],

                // Best Seller Products — 4-Column Banner Showcase
                if (bundle != null) ...[
                  Builder(
                    builder: (context) {
                      final bestSellers = (bundle.bestSellers.isNotEmpty
                              ? bundle.bestSellers
                              : bundle.featuredProducts)
                          .take(8)
                          .toList();
                      if (bestSellers.isEmpty) return const SizedBox.shrink();
                      return Padding(
                        padding: const EdgeInsets.only(bottom: 20),
                        child: Container(
                          decoration: BoxDecoration(
                            borderRadius: BorderRadius.circular(18),
                            border: Border.all(color: RiyanshTheme.linenBorder),
                            color: RiyanshTheme.warmSurface,
                          ),
                          clipBehavior: Clip.antiAlias,
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              Container(
                                padding: const EdgeInsets.fromLTRB(14, 14, 10, 14),
                                decoration: const BoxDecoration(
                                  gradient: LinearGradient(
                                    colors: [RiyanshTheme.forestGreen, RiyanshTheme.forestAccent, RiyanshTheme.woodDark],
                                    begin: Alignment.topLeft,
                                    end: Alignment.bottomRight,
                                  ),
                                ),
                                child: Row(
                                  children: [
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment: CrossAxisAlignment.start,
                                        children: [
                                          Container(
                                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                            decoration: BoxDecoration(
                                              color: RiyanshTheme.peachPill,
                                              borderRadius: BorderRadius.circular(999),
                                            ),
                                            child: const Text(
                                              'BEST SELLERS • TOP 4 PICKS',
                                              style: TextStyle(fontSize: 9.5, fontWeight: FontWeight.w800, color: RiyanshTheme.woodDark, letterSpacing: 0.7),
                                            ),
                                          ),
                                          const SizedBox(height: 6),
                                          Text(
                                            'Customer Favorites',
                                            maxLines: 1,
                                            overflow: TextOverflow.ellipsis,
                                            style: RiyanshTheme.serifHeading(18, color: Colors.white),
                                          ),
                                        ],
                                      ),
                                    ),
                                    TextButton(
                                      onPressed: () => context.go('/catalog?sort=rating'),
                                      style: TextButton.styleFrom(foregroundColor: RiyanshTheme.peachPill),
                                      child: const Text('See All →', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 12)),
                                    ),
                                  ],
                                ),
                              ),
                              Padding(
                                padding: const EdgeInsets.all(10),
                                child: GridView.builder(
                                  shrinkWrap: true,
                                  physics: const NeverScrollableScrollPhysics(),
                                  itemCount: bestSellers.length,
                                  gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                                    crossAxisCount: 4,
                                    crossAxisSpacing: 6,
                                    mainAxisSpacing: 8,
                                    childAspectRatio: 0.62,
                                  ),
                                  itemBuilder: (context, idx) {
                                    final item = bestSellers[idx];
                                    return InkWell(
                                      borderRadius: BorderRadius.circular(10),
                                      onTap: () => context.push('/products/${item.slug}'),
                                      child: Container(
                                        decoration: BoxDecoration(
                                          color: Colors.white,
                                          borderRadius: BorderRadius.circular(10),
                                          border: Border.all(color: RiyanshTheme.linenBorder),
                                        ),
                                        clipBehavior: Clip.antiAlias,
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.stretch,
                                          children: [
                                            Expanded(
                                              child: Stack(
                                                fit: StackFit.expand,
                                                children: [
                                                  Container(
                                                    color: RiyanshTheme.creamSurface,
                                                    child: item.primaryImageUrl.isNotEmpty
                                                        ? Image.network(
                                                            item.primaryImageUrl,
                                                            fit: BoxFit.cover,
                                                            errorBuilder: (_, __, ___) => const Icon(Icons.image_outlined, size: 18, color: RiyanshTheme.woodMedium),
                                                          )
                                                        : const Icon(Icons.image_outlined, size: 18, color: RiyanshTheme.woodMedium),
                                                  ),
                                                  Positioned(
                                                    top: 4,
                                                    left: 4,
                                                    child: Container(
                                                      padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 1),
                                                      decoration: BoxDecoration(
                                                        color: RiyanshTheme.forestGreen.withValues(alpha: 0.88),
                                                        borderRadius: BorderRadius.circular(4),
                                                      ),
                                                      child: const Text(
                                                        'TOP',
                                                        style: TextStyle(fontSize: 7.5, fontWeight: FontWeight.w800, color: Colors.white),
                                                      ),
                                                    ),
                                                  ),
                                                ],
                                              ),
                                            ),
                                            Padding(
                                              padding: const EdgeInsets.fromLTRB(5, 4, 5, 5),
                                              child: Column(
                                                crossAxisAlignment: CrossAxisAlignment.start,
                                                children: [
                                                  Text(
                                                    item.name,
                                                    maxLines: 1,
                                                    overflow: TextOverflow.ellipsis,
                                                    style: const TextStyle(fontSize: 9.5, fontWeight: FontWeight.w600, color: RiyanshTheme.textPrimary),
                                                  ),
                                                  const SizedBox(height: 1),
                                                  Text(
                                                    RiyanshTheme.formatInr(item.displayPrice),
                                                    maxLines: 1,
                                                    overflow: TextOverflow.ellipsis,
                                                    style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w800, color: RiyanshTheme.forestGreen),
                                                  ),
                                                ],
                                              ),
                                            ),
                                          ],
                                        ),
                                      ),
                                    );
                                  },
                                ),
                              ),
                            ],
                          ),
                        ),
                      );
                    },
                  ),
                ],

                // All Category-Wise Product Sliders with Left/Right Arrows
                if (bundle != null && bundle.categorySections.isNotEmpty)
                  for (final CategoryProductSection section in bundle.categorySections)
                    if (section.products.isNotEmpty)
                      _CategoryProductsSlider(
                        section: section,
                        isWishlisted: appState.isWishlisted,
                        onQuickAdd: (id, {bool buyNow = false}) => _quickAdd(id, buyNow: buyNow),
                        onToggleWishlist: _toggleWishlist,
                      ),

                // Featured Products
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text(
                            'SELECTED BY HAND',
                            style: TextStyle(fontSize: 10, fontWeight: FontWeight.w700, letterSpacing: 1.1, color: RiyanshTheme.terracottaClay),
                          ),
                          Text(
                            'Connoisseur Collections',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: RiyanshTheme.serifHeading(19),
                          ),
                        ],
                      ),
                    ),
                    TextButton(
                      onPressed: () => context.go('/catalog'),
                      child: const Text('See All →'),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                if (bundle == null || bundle.featuredProducts.isEmpty)
                  const Card(
                    child: Padding(
                      padding: EdgeInsets.all(24),
                      child: Text(
                        'Curated atelier pieces will appear here once published.',
                        textAlign: TextAlign.center,
                      ),
                    ),
                  )
                else
                  GridView.builder(
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    itemCount: bundle.featuredProducts.length,
                    gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                      crossAxisCount: 2,
                      crossAxisSpacing: 10,
                      mainAxisSpacing: 12,
                      childAspectRatio: 0.62,
                    ),
                    itemBuilder: (context, idx) {
                      final product = bundle.featuredProducts[idx];
                      return ProductCard(
                        product: product,
                        onTap: () => context.push('/products/${product.slug}'),
                        onAddToBag: () => _quickAdd(product.id),
                        onBuyNow: () => _quickAdd(product.id, buyNow: true),
                        isWishlisted: appState.isWishlisted(product.id),
                        onToggleWishlist: () => _toggleWishlist(product.id),
                      );
                    },
                  ),
                const SizedBox(height: 20),

                // Seller Onboarding CTA
                Card(
                  color: RiyanshTheme.warmSurface,
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const StatusChip(
                          label: '₹0 SUBSCRIPTION • MAX 6 KG PARCEL',
                          background: RiyanshTheme.peachPill,
                          foreground: RiyanshTheme.terracotta,
                        ),
                        const SizedBox(height: 8),
                        Text(
                          'Sell Your Handmade Crafts Pan-India',
                          style: RiyanshTheme.serifHeading(18),
                        ),
                        const SizedBox(height: 4),
                        const Text(
                          'Apply with KYC proof, manage up to 6 kg crafts, track net Bank Transfer payouts & 4×6 labels directly in mobile Vendor Studio.',
                          style: TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary),
                        ),
                        const SizedBox(height: 12),
                        Wrap(
                          spacing: 10,
                          runSpacing: 8,
                          children: [
                            ElevatedButton(
                              onPressed: () => context.push('/register/vendor'),
                              style: ElevatedButton.styleFrom(backgroundColor: RiyanshTheme.terracotta),
                              child: const Text('Register Vendor Atelier'),
                            ),
                            OutlinedButton(
                              onPressed: () => context.push('/shops'),
                              child: const Text('Browse Workshops'),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),

                // Legal & Help Links Footer Strip
                Wrap(
                  alignment: WrapAlignment.center,
                  spacing: 4,
                  children: [
                    TextButton(onPressed: () => context.push('/how-it-works'), child: const Text('How It Works')),
                    TextButton(onPressed: () => context.push('/help-desk'), child: const Text('FAQs & Help')),
                    TextButton(onPressed: () => context.push('/pages/privacy-policy'), child: const Text('Privacy')),
                    TextButton(onPressed: () => context.push('/pages/grievance-compliance'), child: const Text('Grievance')),
                  ],
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _SliderArrowButton extends StatelessWidget {
  const _SliderArrowButton({
    required this.icon,
    required this.tooltip,
    required this.onTap,
  });

  final IconData icon;
  final String tooltip;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white.withValues(alpha: 0.94),
      shape: const CircleBorder(side: BorderSide(color: RiyanshTheme.linenBorder)),
      elevation: 2,
      child: InkWell(
        customBorder: const CircleBorder(),
        onTap: onTap,
        child: Tooltip(
          message: tooltip,
          child: SizedBox(
            width: 30,
            height: 30,
            child: Icon(icon, size: 19, color: RiyanshTheme.forestGreen),
          ),
        ),
      ),
    );
  }
}

void _scrollHorizontally(ScrollController controller, double delta) {
  if (!controller.hasClients) return;
  final max = controller.position.maxScrollExtent;
  final target = (controller.offset + delta).clamp(0.0, max);
  controller.animateTo(
    target,
    duration: const Duration(milliseconds: 280),
    curve: Curves.easeOutCubic,
  );
}

class _CategoryAllSlider extends StatefulWidget {
  const _CategoryAllSlider({required this.categories});

  final List<CategoryItem> categories;

  @override
  State<_CategoryAllSlider> createState() => _CategoryAllSliderState();
}

class _CategoryAllSliderState extends State<_CategoryAllSlider> {
  final _scrollCtrl = ScrollController();

  @override
  void dispose() {
    _scrollCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'ALL MATERIAL DEPARTMENTS',
                    style: TextStyle(fontSize: 10, fontWeight: FontWeight.w700, letterSpacing: 1.1, color: RiyanshTheme.terracottaClay),
                  ),
                  Text(
                    'Curated Craft Categories',
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: RiyanshTheme.serifHeading(19),
                  ),
                ],
              ),
            ),
            Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                _SliderArrowButton(
                  icon: Icons.chevron_left_rounded,
                  tooltip: 'Previous Categories',
                  onTap: () => _scrollHorizontally(_scrollCtrl, -230),
                ),
                const SizedBox(width: 6),
                _SliderArrowButton(
                  icon: Icons.chevron_right_rounded,
                  tooltip: 'Next Categories',
                  onTap: () => _scrollHorizontally(_scrollCtrl, 230),
                ),
                TextButton(
                  onPressed: () => context.go('/catalog'),
                  child: const Text('All →'),
                ),
              ],
            ),
          ],
        ),
        const SizedBox(height: 8),
        SizedBox(
          height: 132,
          child: Stack(
            children: [
              ListView.separated(
                controller: _scrollCtrl,
                scrollDirection: Axis.horizontal,
                itemCount: widget.categories.length,
                separatorBuilder: (_, __) => const SizedBox(width: 10),
                itemBuilder: (context, idx) {
                  final cat = widget.categories[idx];
                  final imgUrl = (cat.imagePath != null && cat.imagePath!.isNotEmpty)
                      ? AppConfig.resolveMediaUrl(cat.imagePath!)
                      : '';
                  return InkWell(
                    borderRadius: BorderRadius.circular(14),
                    onTap: () => context.go('/catalog?category=${cat.slug}'),
                    child: Container(
                      width: 110,
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(14),
                        border: Border.all(color: RiyanshTheme.linenBorder),
                      ),
                      clipBehavior: Clip.antiAlias,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Expanded(
                            child: Container(
                              color: RiyanshTheme.warmSurface,
                              child: imgUrl.isNotEmpty
                                  ? Image.network(
                                      imgUrl,
                                      fit: BoxFit.cover,
                                      errorBuilder: (_, __, ___) => const Icon(Icons.category_outlined, color: RiyanshTheme.woodMedium),
                                    )
                                  : const Icon(Icons.category_outlined, color: RiyanshTheme.woodMedium),
                            ),
                          ),
                          Padding(
                            padding: const EdgeInsets.fromLTRB(8, 6, 8, 7),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                if (cat.parentName != null && cat.parentName!.isNotEmpty)
                                  Text(
                                    cat.parentName!,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(fontSize: 9, fontWeight: FontWeight.w700, color: RiyanshTheme.terracottaClay),
                                  ),
                                Text(
                                  cat.name,
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700, color: RiyanshTheme.textPrimary),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  );
                },
              ),
              Positioned(
                left: 2,
                top: 44,
                child: _SliderArrowButton(
                  icon: Icons.chevron_left_rounded,
                  tooltip: 'Slide Left',
                  onTap: () => _scrollHorizontally(_scrollCtrl, -230),
                ),
              ),
              Positioned(
                right: 2,
                top: 44,
                child: _SliderArrowButton(
                  icon: Icons.chevron_right_rounded,
                  tooltip: 'Slide Right',
                  onTap: () => _scrollHorizontally(_scrollCtrl, 230),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 18),
      ],
    );
  }
}

class _CategoryProductsSlider extends StatefulWidget {
  const _CategoryProductsSlider({
    required this.section,
    required this.isWishlisted,
    required this.onQuickAdd,
    required this.onToggleWishlist,
  });

  final CategoryProductSection section;
  final bool Function(int productId) isWishlisted;
  final void Function(int productId, {bool buyNow}) onQuickAdd;
  final void Function(int productId) onToggleWishlist;

  @override
  State<_CategoryProductsSlider> createState() => _CategoryProductsSliderState();
}

class _CategoryProductsSliderState extends State<_CategoryProductsSlider> {
  final _scrollCtrl = ScrollController();

  @override
  void dispose() {
    _scrollCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final section = widget.section;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'CATEGORY COLLECTION',
                    style: TextStyle(fontSize: 10, fontWeight: FontWeight.w700, letterSpacing: 1.1, color: RiyanshTheme.terracottaClay),
                  ),
                  Text(
                    section.category.name,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: RiyanshTheme.serifHeading(18),
                  ),
                ],
              ),
            ),
            Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                _SliderArrowButton(
                  icon: Icons.chevron_left_rounded,
                  tooltip: 'Previous ${section.category.name}',
                  onTap: () => _scrollHorizontally(_scrollCtrl, -220),
                ),
                const SizedBox(width: 6),
                _SliderArrowButton(
                  icon: Icons.chevron_right_rounded,
                  tooltip: 'Next ${section.category.name}',
                  onTap: () => _scrollHorizontally(_scrollCtrl, 220),
                ),
                TextButton(
                  onPressed: () => context.go('/catalog?category=${section.category.slug}'),
                  child: const Text('See All →'),
                ),
              ],
            ),
          ],
        ),
        const SizedBox(height: 6),
        SizedBox(
          height: 294,
          child: Stack(
            children: [
              ListView.separated(
                controller: _scrollCtrl,
                scrollDirection: Axis.horizontal,
                itemCount: section.products.length,
                separatorBuilder: (_, __) => const SizedBox(width: 10),
                itemBuilder: (context, pIdx) {
                  final product = section.products[pIdx];
                  return SizedBox(
                    width: 174,
                    child: ProductCard(
                      product: product,
                      onTap: () => context.push('/products/${product.slug}'),
                      onAddToBag: () => widget.onQuickAdd(product.id),
                      onBuyNow: () => widget.onQuickAdd(product.id, buyNow: true),
                      isWishlisted: widget.isWishlisted(product.id),
                      onToggleWishlist: () => widget.onToggleWishlist(product.id),
                    ),
                  );
                },
              ),
              Positioned(
                left: 2,
                top: 72,
                child: _SliderArrowButton(
                  icon: Icons.chevron_left_rounded,
                  tooltip: 'Slide Left',
                  onTap: () => _scrollHorizontally(_scrollCtrl, -220),
                ),
              ),
              Positioned(
                right: 2,
                top: 72,
                child: _SliderArrowButton(
                  icon: Icons.chevron_right_rounded,
                  tooltip: 'Slide Right',
                  onTap: () => _scrollHorizontally(_scrollCtrl, 220),
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 18),
      ],
    );
  }
}
