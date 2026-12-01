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

  Future<void> _quickAdd(int productId) async {
    final appState = AppScope.of(context);
    if (appState.user == null) {
      context.push('/login');
      return;
    }
    try {
      final cart = await appState.customerRepo.addToCart(productId: productId);
      appState.setCart(cart);
      if (mounted) showAppSnack(context, 'Added to your bag.');
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final vm = _vm!;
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
                // Search Strip
                TextField(
                  controller: _searchController,
                  textInputAction: TextInputAction.search,
                  onSubmitted: (val) => context.go('/catalog?q=${Uri.encodeComponent(val.trim())}'),
                  decoration: InputDecoration(
                    hintText: 'Search wooden decor, macrame wall hangings...',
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

                // Hero Card
                Container(
                  padding: const EdgeInsets.all(20),
                  decoration: BoxDecoration(
                    color: RiyanshTheme.forestGreen,
                    borderRadius: BorderRadius.circular(18),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const StatusChip(
                        label: 'FREE ₹0 CHECKOUT SHIPPING • INDIA CRAFT',
                        background: RiyanshTheme.mintPill,
                        foreground: RiyanshTheme.forestGreen,
                      ),
                      const SizedBox(height: 12),
                      const Text(
                        'Handcrafted Warmth for Mindful Homes',
                        style: TextStyle(
                          fontSize: 23,
                          fontWeight: FontWeight.w700,
                          color: Colors.white,
                          height: 1.2,
                        ),
                      ),
                      const SizedBox(height: 8),
                      const Text(
                        'Solid Sheesham woodcraft & 4mm cotton macrame direct from KYC-verified Indian artisans.',
                        style: TextStyle(fontSize: 13, color: Color(0xFFB2CDBD), height: 1.4),
                      ),
                      const SizedBox(height: 14),
                      Wrap(
                        spacing: 10,
                        runSpacing: 8,
                        children: [
                          ElevatedButton(
                            onPressed: () => context.go('/catalog'),
                            style: ElevatedButton.styleFrom(
                              backgroundColor: Colors.white,
                              foregroundColor: RiyanshTheme.forestGreen,
                            ),
                            child: const Text('Explore Catalog'),
                          ),
                          OutlinedButton(
                            onPressed: () => context.push('/how-it-works'),
                            style: OutlinedButton.styleFrom(
                              foregroundColor: Colors.white,
                              side: const BorderSide(color: Colors.white38),
                            ),
                            child: const Text('How It Works'),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 16),

                if (vm.error != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: Card(
                      color: const Color(0xFFFFDAD6),
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Text(vm.error!, style: const TextStyle(color: RiyanshTheme.danger)),
                      ),
                    ),
                  ),

                // Categories Horizontal Pills
                if (bundle != null && bundle.categories.isNotEmpty) ...[
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Text(
                        'Craft Categories',
                        style: TextStyle(fontSize: 17, fontWeight: FontWeight.w700),
                      ),
                      TextButton(
                        onPressed: () => context.go('/catalog'),
                        child: const Text('View All'),
                      ),
                    ],
                  ),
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
                    const Text(
                      'Connoisseur Collections',
                      style: TextStyle(fontSize: 17, fontWeight: FontWeight.w700),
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
                      mainAxisSpacing: 10,
                      childAspectRatio: 0.65,
                    ),
                    itemBuilder: (context, idx) {
                      final product = bundle.featuredProducts[idx];
                      return ProductCard(
                        product: product,
                        onTap: () => context.push('/products/${product.slug}'),
                        onAddToBag: () => _quickAdd(product.id),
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
                        const Text(
                          'Sell Your Handmade Crafts Pan-India',
                          style: TextStyle(fontSize: 16, fontWeight: FontWeight.w700),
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
