import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/brand_app_bar.dart';
import '../../../core/widgets/product_card.dart';
import '../../../core/widgets/status_chip.dart';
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
                    prefixIcon: const Icon(Icons.search),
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
                            icon: const Icon(Icons.store_outlined, size: 16),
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

                // Categories Horizontal Pills
                if (bundle != null && bundle.categories.isNotEmpty) ...[
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            const Text(
                              'ROOTS & RITUALS',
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
                      TextButton(
                        onPressed: () => context.go('/catalog'),
                        child: const Text('View All →'),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                  SizedBox(
                    height: 44,
                    child: ListView.separated(
                      scrollDirection: Axis.horizontal,
                      itemCount: bundle.categories.length,
                      separatorBuilder: (_, __) => const SizedBox(width: 8),
                      itemBuilder: (context, idx) {
                        final cat = bundle.categories[idx];
                        return ActionChip(
                          label: Text(cat.name),
                          backgroundColor: Colors.white,
                          side: const BorderSide(color: RiyanshTheme.linenBorder),
                          onPressed: () => context.go('/catalog?category=${cat.slug}'),
                        );
                      },
                    ),
                  ),
                  const SizedBox(height: 18),
                ],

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
                    TextButton(onPressed: () => context.push('/pages/terms-conditions'), child: const Text('Terms')),
                    TextButton(onPressed: () => context.push('/pages/shipping-returns'), child: const Text('Returns')),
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
