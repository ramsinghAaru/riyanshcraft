import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/app_state.dart';
import '../../../core/widgets/brand_app_bar.dart';
import '../../../core/widgets/product_card.dart';
import '../view_models/catalog_view_model.dart';

class CatalogScreen extends StatefulWidget {
  const CatalogScreen({
    super.key,
    this.initialQuery = '',
    this.initialCategory = '',
  });

  final String initialQuery;
  final String initialCategory;

  @override
  State<CatalogScreen> createState() => _CatalogScreenState();
}

class _CatalogScreenState extends State<CatalogScreen> {
  CatalogViewModel? _vm;
  late final TextEditingController _searchController;

  @override
  void initState() {
    super.initState();
    _searchController = TextEditingController(text: widget.initialQuery);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_vm == null) {
      _vm = CatalogViewModel(marketplaceRepository: AppScope.of(context).marketplaceRepo)
        ..load(query: widget.initialQuery, categorySlug: widget.initialCategory);
    }
  }

  @override
  void didUpdateWidget(covariant CatalogScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.initialQuery != widget.initialQuery ||
        oldWidget.initialCategory != widget.initialCategory) {
      _searchController.text = widget.initialQuery;
      _vm?.load(query: widget.initialQuery, categorySlug: widget.initialCategory);
    }
  }

  @override
  void dispose() {
    _searchController.dispose();
    _vm?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final vm = _vm!;
    final appState = AppScope.of(context);

    return Scaffold(
      appBar: const BrandAppBar(title: 'Craft Catalog'),
      body: AnimatedBuilder(
        animation: vm,
        builder: (context, _) {
          return Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
                child: Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _searchController,
                        textInputAction: TextInputAction.search,
                        onSubmitted: (val) => vm.load(query: val),
                        decoration: InputDecoration(
                          hintText: 'Search SKU, craft title...',
                          prefixIcon: const Icon(Icons.search),
                          suffixIcon: _searchController.text.isNotEmpty
                              ? IconButton(
                                  icon: const Icon(Icons.clear),
                                  onPressed: () {
                                    _searchController.clear();
                                    vm.load(query: '', categorySlug: '');
                                  },
                                )
                              : null,
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    DropdownButton<String>(
                      value: vm.sort,
                      underline: const SizedBox.shrink(),
                      items: const [
                        DropdownMenuItem(value: 'latest', child: Text('Newest')),
                        DropdownMenuItem(value: 'price_asc', child: Text('Price ↑')),
                        DropdownMenuItem(value: 'price_desc', child: Text('Price ↓')),
                        DropdownMenuItem(value: 'rating', child: Text('Top Rated')),
                      ],
                      onChanged: (val) {
                        if (val != null) vm.load(sort: val);
                      },
                    ),
                  ],
                ),
              ),
              if (vm.categorySlug.isNotEmpty)
                Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  child: Row(
                    children: [
                      InputChip(
                        label: Text('Category: ${vm.categorySlug}'),
                        onDeleted: () => vm.load(categorySlug: ''),
                      ),
                    ],
                  ),
                ),
              Expanded(
                child: vm.loading
                    ? const Center(child: CircularProgressIndicator())
                    : vm.products.isEmpty
                        ? const Center(child: Text('No matching craft items found.'))
                        : RefreshIndicator(
                            onRefresh: () => vm.load(),
                            child: GridView.builder(
                              padding: const EdgeInsets.all(16),
                              itemCount: vm.products.length,
                              gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                                crossAxisCount: 2,
                                crossAxisSpacing: 10,
                                mainAxisSpacing: 12,
                                childAspectRatio: 0.62,
                              ),
                                itemBuilder: (context, idx) {
                                final p = vm.products[idx];
                                return ProductCard(
                                  product: p,
                                  onTap: () => context.push('/products/${p.slug}'),
                                  isWishlisted: appState.isWishlisted(p.id),
                                  onToggleWishlist: () async {
                                    if (appState.user == null) {
                                      context.push('/login');
                                      return;
                                    }
                                    try {
                                      final added = await appState.toggleWishlist(p.id);
                                      if (context.mounted && added != null) {
                                        showAppSnack(context, added ? 'Saved to wishlist.' : 'Removed from wishlist.');
                                      }
                                    } catch (e) {
                                      if (context.mounted) showAppSnack(context, e.toString(), isError: true);
                                    }
                                  },
                                  onAddToBag: () async {
                                    if (appState.user == null) {
                                      context.push('/login');
                                      return;
                                    }
                                    try {
                                      final cart = await appState.customerRepo.addToCart(productId: p.id);
                                      appState.setCart(cart);
                                      if (context.mounted) showAppSnack(context, 'Added to atelier bag.');
                                    } catch (e) {
                                      if (context.mounted) showAppSnack(context, e.toString(), isError: true);
                                    }
                                  },
                                  onBuyNow: () async {
                                    if (appState.user == null) {
                                      context.push('/login');
                                      return;
                                    }
                                    try {
                                      final cart = await appState.customerRepo.addToCart(productId: p.id);
                                      appState.setCart(cart);
                                      if (context.mounted) context.go('/cart');
                                    } catch (e) {
                                      if (context.mounted) showAppSnack(context, e.toString(), isError: true);
                                    }
                                  },
                                );
                              },
                            ),
                          ),
              ),
            ],
          );
        },
      ),
    );
  }
}
