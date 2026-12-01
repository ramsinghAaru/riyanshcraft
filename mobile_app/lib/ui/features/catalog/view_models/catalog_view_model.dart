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

  String _sort = 'latest';
  String get sort => _sort;

  List<ProductItem> _products = const [];
  List<ProductItem> get products => _products;

  Future<void> load({
    String? query,
    String? categorySlug,
    String? sort,
  }) async {
    if (query != null) _query = query;
    if (categorySlug != null) _categorySlug = categorySlug;
    if (sort != null) _sort = sort;

    _loading = true;
    _error = null;
    notifyListeners();
    try {
      _products = await _repo.fetchProducts(
        query: _query,
        categorySlug: _categorySlug,
        sort: _sort,
      );
    } catch (e) {
      _error = e.toString();
    } finally {
      _loading = false;
      notifyListeners();
    }
  }
}
