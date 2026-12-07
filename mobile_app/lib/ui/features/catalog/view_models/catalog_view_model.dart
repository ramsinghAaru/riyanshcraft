import 'package:flutter/foundation.dart';

import '../../../../data/repositories/marketplace_repository.dart';
import '../../../../domain/models/marketplace_models.dart';

class CatalogViewModel extends ChangeNotifier {
  CatalogViewModel({required MarketplaceRepository marketplaceRepository})
      : _repo = marketplaceRepository;

  final MarketplaceRepository _repo;

  bool _loading = false;
  bool get loading => _loading;

  String? _error;
  String? get error => _error;

  String _query = '';
  String get query => _query;

  String _categorySlug = '';
  String get categorySlug => _categorySlug;

  String _priceBand = '';
  String get priceBand => _priceBand;

  String _sort = 'latest';
  String get sort => _sort;

  bool _gridView = true;
  bool get gridView => _gridView;

  List<CategoryItem> _categories = const [];
  List<CategoryItem> get categories => _categories;

  List<ProductItem> _products = const [];
  List<ProductItem> get products => _products;

  bool get hasActiveFilters =>
      _query.trim().isNotEmpty ||
      _categorySlug.isNotEmpty ||
      _priceBand.isNotEmpty ||
      _sort != 'latest';

  void setGridView(bool isGrid) {
    if (_gridView == isGrid) return;
    _gridView = isGrid;
    notifyListeners();
  }

  Future<void> clearFilters() async {
    await load(query: '', categorySlug: '', priceBand: '', sort: 'latest');
  }

  Future<void> load({
    String? query,
    String? categorySlug,
    String? priceBand,
    String? sort,
  }) async {
    if (query != null) _query = query;
    if (categorySlug != null) _categorySlug = categorySlug;
    if (priceBand != null) _priceBand = priceBand;
    if (sort != null) _sort = sort;

    double? minPrice;
    double? maxPrice;
    if (_priceBand == 'under_999') {
      maxPrice = 999;
    } else if (_priceBand == '1000_2499') {
      minPrice = 1000;
      maxPrice = 2499;
    } else if (_priceBand == '2500_plus') {
      minPrice = 2500;
    }

    _loading = true;
    _error = null;
    notifyListeners();
    try {
      if (_categories.isEmpty) {
        final catsFuture = _repo.fetchCategories().catchError((_) => const <CategoryItem>[]);
        final prodsFuture = _repo.fetchProducts(
          query: _query,
          categorySlug: _categorySlug,
          minPrice: minPrice,
          maxPrice: maxPrice,
          sort: _sort,
        );
        final results = await Future.wait([catsFuture, prodsFuture]);
        _categories = results[0] as List<CategoryItem>;
        _products = results[1] as List<ProductItem>;
      } else {
        _products = await _repo.fetchProducts(
          query: _query,
          categorySlug: _categorySlug,
          minPrice: minPrice,
          maxPrice: maxPrice,
          sort: _sort,
        );
      }
    } catch (e) {
      _error = e.toString();
    } finally {
      _loading = false;
      notifyListeners();
    }
  }
}
