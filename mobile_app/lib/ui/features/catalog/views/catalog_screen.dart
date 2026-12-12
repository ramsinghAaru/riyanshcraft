import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../../config/app_config.dart';
import '../../../../domain/models/marketplace_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/brand_app_bar.dart';
import '../../../core/widgets/product_card.dart';
import '../../../core/widgets/theme_png_icon.dart';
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

  List<DropdownMenuItem<String>> _buildCategoryMenuItems(List<CategoryItem> tree) {
    final items = <DropdownMenuItem<String>>[
      const DropdownMenuItem(value: '', child: Text('All Categories', overflow: TextOverflow.ellipsis)),
    ];
    for (final parent in tree) {
      items.add(
        DropdownMenuItem(
          value: parent.slug,
          child: Text(parent.name, overflow: TextOverflow.ellipsis),
        ),
      );
      for (final child in parent.children) {
        items.add(
          DropdownMenuItem(
            value: child.slug,
            child: Text('↳ ${child.name}', overflow: TextOverflow.ellipsis),
          ),
        );
      }
    }
    return items;
  }

  Future<void> _handleToggleWishlist(BuildContext context, AppState appState, ProductItem p) async {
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
  }

  Future<void> _handleAddToBag(BuildContext context, AppState appState, ProductItem p, {bool buyNow = false}) async {
    if (appState.user == null) {
      context.push('/login');
      return;
    }
    try {
      final cart = await appState.customerRepo.addToCart(productId: p.id);
      appState.setCart(cart);
      if (context.mounted) {
        if (buyNow) {
          context.go('/cart');
        } else {
          showAppSnack(context, 'Added to atelier bag.');
        }
      }
    } catch (e) {
      if (context.mounted) showAppSnack(context, e.toString(), isError: true);
    }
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
          final catItems = _buildCategoryMenuItems(vm.categories);
          final catValue = catItems.any((it) => it.value == vm.categorySlug) ? vm.categorySlug : '';

          return Column(
            children: [
              // Web-Aligned Multi-Tier Search & Filter Card
              Container(
                width: double.infinity,
                margin: const EdgeInsets.fromLTRB(12, 10, 12, 6),
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: Colors.white,
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(color: RiyanshTheme.linenBorder),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    // 1. Search Bar + Grid/List Toggle
                    Row(
                      children: [
                        Expanded(
                          child: TextField(
                            controller: _searchController,
                            textInputAction: TextInputAction.search,
                            onSubmitted: (val) => vm.load(query: val),
                            decoration: InputDecoration(
                              isDense: true,
                              contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                              hintText: 'Search SKU, craft, decor...',
                              prefixIcon: const Padding(
                                padding: EdgeInsets.all(10),
                                child: ThemePngIcon('search', size: 20, radius: 5),
                              ),
                              suffixIcon: _searchController.text.isNotEmpty
                                  ? IconButton(
                                      icon: const Icon(Icons.clear, size: 18),
                                      onPressed: () {
                                        _searchController.clear();
                                        vm.load(query: '');
                                      },
                                    )
                                  : null,
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Container(
                          decoration: BoxDecoration(
                            color: RiyanshTheme.sandSurface,
                            borderRadius: BorderRadius.circular(10),
                          ),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              IconButton(
                                visualDensity: VisualDensity.compact,
                                tooltip: 'Grid View',
                                icon: Icon(
                                  Icons.grid_view_rounded,
                                  size: 18,
                                  color: vm.gridView ? RiyanshTheme.forestGreen : RiyanshTheme.textSecondary,
                                ),
                                onPressed: () => vm.setGridView(true),
                              ),
                              IconButton(
                                visualDensity: VisualDensity.compact,
                                tooltip: 'List View',
                                icon: Icon(
                                  Icons.view_list_rounded,
                                  size: 20,
                                  color: !vm.gridView ? RiyanshTheme.forestGreen : RiyanshTheme.textSecondary,
                                ),
                                onPressed: () => vm.setGridView(false),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),

                    // 2. Category + Valuation Tier (Price) + Sort Dropdowns
                    Row(
                      children: [
                        Expanded(
                          flex: 4,
                          child: DropdownButtonFormField<String>(
                            initialValue: catValue,
                            isExpanded: true,
                            decoration: const InputDecoration(
                              isDense: true,
                              contentPadding: EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                              labelText: 'Category',
                            ),
                            items: catItems,
                            onChanged: (val) => vm.load(categorySlug: val ?? ''),
                          ),
                        ),
                        const SizedBox(width: 6),
                        Expanded(
                          flex: 3,
                          child: DropdownButtonFormField<String>(
                            initialValue: vm.priceBand,
                            isExpanded: true,
                            decoration: const InputDecoration(
                              isDense: true,
                              contentPadding: EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                              labelText: 'Price',
                            ),
                            items: const [
                              DropdownMenuItem(value: '', child: Text('All Prices', overflow: TextOverflow.ellipsis)),
                              DropdownMenuItem(value: 'under_999', child: Text('Under ₹999', overflow: TextOverflow.ellipsis)),
                              DropdownMenuItem(value: '1000_2499', child: Text('₹1k – ₹2.5k', overflow: TextOverflow.ellipsis)),
                              DropdownMenuItem(value: '2500_plus', child: Text('₹2,500+', overflow: TextOverflow.ellipsis)),
                            ],
                            onChanged: (val) => vm.load(priceBand: val ?? ''),
                          ),
                        ),
                        const SizedBox(width: 6),
                        Expanded(
                          flex: 3,
                          child: DropdownButtonFormField<String>(
                            initialValue: vm.sort,
                            isExpanded: true,
                            decoration: const InputDecoration(
                              isDense: true,
                              contentPadding: EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                              labelText: 'Sort',
                            ),
                            items: const [
                              DropdownMenuItem(value: 'latest', child: Text('Latest', overflow: TextOverflow.ellipsis)),
                              DropdownMenuItem(value: 'price_asc', child: Text('Price ↑', overflow: TextOverflow.ellipsis)),
                              DropdownMenuItem(value: 'price_desc', child: Text('Price ↓', overflow: TextOverflow.ellipsis)),
                              DropdownMenuItem(value: 'rating', child: Text('Top Rated', overflow: TextOverflow.ellipsis)),
                            ],
                            onChanged: (val) {
                              if (val != null) vm.load(sort: val);
                            },
                          ),
                        ),
                      ],
                    ),

                    // 3. Quick Category Pills + Reset
                    if (vm.categories.isNotEmpty || vm.hasActiveFilters) ...[
                      const SizedBox(height: 8),
                      SingleChildScrollView(
                        scrollDirection: Axis.horizontal,
                        child: Row(
                          children: [
                            Padding(
                              padding: const EdgeInsets.only(right: 6),
                              child: ChoiceChip(
                                visualDensity: VisualDensity.compact,
                                label: const Text('All', style: TextStyle(fontSize: 11)),
                                selected: vm.categorySlug.isEmpty,
                                selectedColor: RiyanshTheme.forestGreen,
                                labelStyle: TextStyle(
                                  color: vm.categorySlug.isEmpty ? Colors.white : RiyanshTheme.textPrimary,
                                  fontWeight: FontWeight.w600,
                                ),
                                onSelected: (_) => vm.load(categorySlug: ''),
                              ),
                            ),
                            for (final cat in vm.categories)
                              Padding(
                                padding: const EdgeInsets.only(right: 6),
                                child: ChoiceChip(
                                  visualDensity: VisualDensity.compact,
                                  label: Text(cat.name, style: const TextStyle(fontSize: 11)),
                                  selected: vm.categorySlug == cat.slug,
                                  selectedColor: RiyanshTheme.forestGreen,
                                  labelStyle: TextStyle(
                                    color: vm.categorySlug == cat.slug ? Colors.white : RiyanshTheme.textPrimary,
                                    fontWeight: FontWeight.w600,
                                  ),
                                  onSelected: (_) => vm.load(categorySlug: cat.slug),
                                ),
                              ),
                            if (vm.hasActiveFilters)
                              TextButton.icon(
                                onPressed: () {
                                  _searchController.clear();
                                  vm.clearFilters();
                                },
                                icon: const Icon(Icons.refresh, size: 15),
                                label: const Text('Reset', style: TextStyle(fontSize: 11.5)),
                              ),
                          ],
                        ),
                      ),
                    ],
                  ],
                ),
              ),

              Expanded(
                child: vm.loading
                    ? const Center(child: CircularProgressIndicator())
                    : vm.products.isEmpty
                        ? Center(
                            child: Column(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                const Text('No matching items found.'),
                                if (vm.hasActiveFilters) ...[
                                  const SizedBox(height: 8),
                                  OutlinedButton(
                                    onPressed: () {
                                      _searchController.clear();
                                      vm.clearFilters();
                                    },
                                    child: const Text('Reset Filters'),
                                  ),
                                ],
                              ],
                            ),
                          )
                        : RefreshIndicator(
                            onRefresh: () => vm.load(),
                            child: vm.gridView
                                ? GridView.builder(
                                    padding: const EdgeInsets.fromLTRB(12, 6, 12, 16),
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
                                        onToggleWishlist: () => _handleToggleWishlist(context, appState, p),
                                        onAddToBag: () => _handleAddToBag(context, appState, p),
                                        onBuyNow: () => _handleAddToBag(context, appState, p, buyNow: true),
                                      );
                                    },
                                  )
                                : ListView.builder(
                                    padding: const EdgeInsets.fromLTRB(12, 6, 12, 16),
                                    itemCount: vm.products.length,
                                    itemBuilder: (context, idx) {
                                      final p = vm.products[idx];
                                      final img = AppConfig.resolveMediaUrl(p.primaryImageUrl);
                                      final wishlisted = appState.isWishlisted(p.id);
                                      return Card(
                                        margin: const EdgeInsets.only(bottom: 10),
                                        child: InkWell(
                                          borderRadius: BorderRadius.circular(14),
                                          onTap: () => context.push('/products/${p.slug}'),
                                          child: Padding(
                                            padding: const EdgeInsets.all(10),
                                            child: Row(
                                              children: [
                                                ClipRRect(
                                                  borderRadius: BorderRadius.circular(10),
                                                  child: img.isNotEmpty
                                                      ? Image.network(
                                                          img,
                                                          width: 84,
                                                          height: 84,
                                                          fit: BoxFit.cover,
                                                          errorBuilder: (_, __, ___) => _listFallbackThumb(),
                                                        )
                                                      : _listFallbackThumb(),
                                                ),
                                                const SizedBox(width: 12),
                                                Expanded(
                                                  child: Column(
                                                    crossAxisAlignment: CrossAxisAlignment.start,
                                                    children: [
                                                      Text(
                                                        p.name,
                                                        maxLines: 2,
                                                        overflow: TextOverflow.ellipsis,
                                                        style: RiyanshTheme.serifHeading(14.5),
                                                      ),
                                                      if (p.shop?.name != null)
                                                        Text(
                                                          p.shop!.name,
                                                          maxLines: 1,
                                                          overflow: TextOverflow.ellipsis,
                                                          style: const TextStyle(fontSize: 11, color: RiyanshTheme.woodMedium),
                                                        ),
                                                      const SizedBox(height: 4),
                                                      Row(
                                                        children: [
                                                          Text(
                                                            RiyanshTheme.formatInr(p.displayPrice),
                                                            style: const TextStyle(
                                                              fontWeight: FontWeight.w800,
                                                              color: RiyanshTheme.forestGreen,
                                                              fontSize: 14,
                                                            ),
                                                          ),
                                                          if (p.displayMrp > p.displayPrice) ...[
                                                            const SizedBox(width: 6),
                                                            Text(
                                                              RiyanshTheme.formatInr(p.displayMrp),
                                                              style: const TextStyle(
                                                                decoration: TextDecoration.lineThrough,
                                                                fontSize: 11,
                                                                color: RiyanshTheme.textSecondary,
                                                              ),
                                                            ),
                                                          ],
                                                        ],
                                                      ),
                                                    ],
                                                  ),
                                                ),
                                                Column(
                                                  children: [
                                                    IconButton(
                                                      onPressed: () => _handleToggleWishlist(context, appState, p),
                                                      icon: ThemePngIcon(
                                                        wishlisted ? 'wishlist-active' : 'wishlist',
                                                        size: 22,
                                                      ),
                                                    ),
                                                    IconButton(
                                                      onPressed: p.stockQuantity <= 0 ? null : () => _handleAddToBag(context, appState, p),
                                                      icon: const ThemePngIcon('bag', size: 22),
                                                    ),
                                                  ],
                                                ),
                                              ],
                                            ),
                                          ),
                                        ),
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

  Widget _listFallbackThumb() {
    return Container(
      width: 84,
      height: 84,
      color: RiyanshTheme.creamSurface,
      child: const Icon(Icons.image_outlined, color: RiyanshTheme.woodMedium),
    );
  }
}
