import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../../config/app_config.dart';
import '../../../../domain/models/marketplace_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/brand_app_bar.dart';

class WishlistScreen extends StatefulWidget {
  const WishlistScreen({super.key});

  @override
  State<WishlistScreen> createState() => _WishlistScreenState();
}

class _WishlistScreenState extends State<WishlistScreen> {
  bool _loading = false;
  bool _initialized = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_initialized) return;
    _initialized = true;
    final appState = AppScope.of(context);
    if (appState.user != null && appState.wishlistItems.isEmpty) {
      Future.microtask(_refresh);
    }
  }

  Future<void> _refresh() async {
    final appState = AppScope.of(context);
    if (appState.user == null) return;
    setState(() => _loading = true);
    try {
      await appState.refreshWishlist();
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _addToBag(ProductItem product, {required bool buyNow}) async {
    final appState = AppScope.of(context);
    try {
      final cart = await appState.customerRepo.addToCart(productId: product.id, quantity: 1);
      appState.setCart(cart);
      if (!mounted) return;
      showAppSnack(context, 'Added "${product.name}" to your bag.');
      if (buyNow) context.go('/cart');
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _remove(ProductItem product) async {
    final appState = AppScope.of(context);
    try {
      await appState.toggleWishlist(product.id);
      if (mounted) showAppSnack(context, 'Removed "${product.name}" from wishlist.');
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final appState = AppScope.of(context);
    final user = appState.user;
    final items = appState.wishlistItems;

    return Scaffold(
      appBar: const BrandAppBar(title: 'Curated Wishlist'),
      body: user == null
          ? Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.favorite_border_rounded, size: 52, color: RiyanshTheme.terracotta),
                    const SizedBox(height: 12),
                    Text(
                      'Sign in to Save Handmade Favorites',
                      style: RiyanshTheme.serifHeading(20),
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: 8),
                    const Text(
                      'Keep your favourite Sheesham woodwork & macramé crafts synced across Website and App.',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 12.5, color: RiyanshTheme.textSecondary),
                    ),
                    const SizedBox(height: 16),
                    ElevatedButton(
                      onPressed: () => context.push('/login'),
                      child: const Text('Sign In to Wishlist →'),
                    ),
                  ],
                ),
              ),
            )
          : RefreshIndicator(
              onRefresh: _refresh,
              child: _loading && items.isEmpty
                  ? const Center(child: CircularProgressIndicator())
                  : items.isEmpty
                      ? ListView(
                          padding: const EdgeInsets.all(24),
                          children: [
                            Card(
                              child: Padding(
                                padding: const EdgeInsets.all(24),
                                child: Column(
                                  children: [
                                    const Icon(Icons.favorite_border_rounded, size: 48, color: RiyanshTheme.terracotta),
                                    const SizedBox(height: 10),
                                    Text('Your Curated Wishlist is Empty', style: RiyanshTheme.serifHeading(19), textAlign: TextAlign.center),
                                    const SizedBox(height: 6),
                                    const Text(
                                      'Tap the heart icon on any handcrafted piece to save it here.',
                                      textAlign: TextAlign.center,
                                      style: TextStyle(fontSize: 12.5, color: RiyanshTheme.textSecondary),
                                    ),
                                    const SizedBox(height: 14),
                                    ElevatedButton(
                                      onPressed: () => context.go('/catalog'),
                                      child: const Text('Explore Collection →'),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          ],
                        )
                      : ListView.separated(
                          padding: const EdgeInsets.all(16),
                          itemCount: items.length,
                          separatorBuilder: (_, __) => const SizedBox(height: 10),
                          itemBuilder: (_, idx) {
                            final prod = items[idx];
                            final imgUrl = prod.primaryImageUrl;
                            return Card(
                              child: Padding(
                                padding: const EdgeInsets.all(12),
                                child: Row(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    InkWell(
                                      onTap: () => context.push('/products/${prod.slug}'),
                                      child: ClipRRect(
                                        borderRadius: BorderRadius.circular(10),
                                        child: Container(
                                          width: 76,
                                          height: 76,
                                          color: RiyanshTheme.warmSurface,
                                          child: imgUrl.isNotEmpty
                                              ? Image.network(
                                                  imgUrl,
                                                  fit: BoxFit.cover,
                                                  errorBuilder: (_, __, ___) => Image.asset('assets/images/riyansh-logo.png'),
                                                )
                                              : Image.asset('assets/images/riyansh-logo.png'),
                                        ),
                                      ),
                                    ),
                                    const SizedBox(width: 12),
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment: CrossAxisAlignment.start,
                                        children: [
                                          if (prod.shop?.name != null)
                                            Text(
                                              prod.shop!.name.toUpperCase(),
                                              maxLines: 1,
                                              overflow: TextOverflow.ellipsis,
                                              style: const TextStyle(fontSize: 9.5, fontWeight: FontWeight.w700, color: RiyanshTheme.terracotta, letterSpacing: 0.6),
                                            ),
                                          InkWell(
                                            onTap: () => context.push('/products/${prod.slug}'),
                                            child: Text(
                                              prod.name,
                                              maxLines: 2,
                                              overflow: TextOverflow.ellipsis,
                                              style: RiyanshTheme.serifHeading(15),
                                            ),
                                          ),
                                          const SizedBox(height: 4),
                                          Text(
                                            RiyanshTheme.formatInr(prod.displayPrice),
                                            style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700, color: RiyanshTheme.forestGreen),
                                          ),
                                          const SizedBox(height: 8),
                                          Wrap(
                                            spacing: 6,
                                            runSpacing: 6,
                                            children: [
                                              ElevatedButton.icon(
                                                style: ElevatedButton.styleFrom(
                                                  minimumSize: const Size(0, 34),
                                                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                                                ),
                                                onPressed: prod.stockQuantity > 0 ? () => _addToBag(prod, buyNow: false) : null,
                                                icon: const Icon(Icons.shopping_bag_outlined, size: 15),
                                                label: const Text('Add', style: TextStyle(fontSize: 11.5)),
                                              ),
                                              ElevatedButton.icon(
                                                style: ElevatedButton.styleFrom(
                                                  backgroundColor: RiyanshTheme.terracotta,
                                                  minimumSize: const Size(0, 34),
                                                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                                                ),
                                                onPressed: prod.stockQuantity > 0 ? () => _addToBag(prod, buyNow: true) : null,
                                                icon: const Icon(Icons.flash_on_rounded, size: 15),
                                                label: const Text('Buy', style: TextStyle(fontSize: 11.5)),
                                              ),
                                              IconButton(
                                                tooltip: 'Remove from Wishlist',
                                                onPressed: () => _remove(prod),
                                                icon: const Icon(Icons.delete_outline_rounded, color: RiyanshTheme.danger, size: 20),
                                              ),
                                            ],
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
    );
  }
}
