import '../../domain/models/commerce_models.dart';
import '../../domain/models/marketplace_models.dart';
import '../../domain/models/vendor_models.dart';
import '../services/api_client.dart';

class VendorRepository {
  VendorRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<({VendorDashboardStats stats, List<VendorOrderSummary> recentOrders})> fetchOverview() async {
    final json = await _api.get('/vendor/dashboard');
    final stats = VendorDashboardStats.fromJson(
      (json['stats'] as Map<String, dynamic>?) ?? const <String, dynamic>{},
    );
    final recent = ((json['recent_orders'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(VendorOrderSummary.fromJson)
        .toList();
    return (stats: stats, recentOrders: recent);
  }

  Future<List<CategoryItem>> fetchCategories() async {
    final json = await _api.get('/vendor/categories');
    return ((json['categories'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(CategoryItem.fromJson)
        .toList();
  }

  Future<List<ProductItem>> fetchProducts() async {
    final json = await _api.get('/vendor/products');
    return ((json['data'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(ProductItem.fromJson)
        .toList();
  }

  Future<ProductItem> createProduct({
    required int categoryId,
    required String sku,
    required String name,
    required double regularPrice,
    double? salePrice,
    required int stockQuantity,
    required double weightGrams,
    required String shortDescription,
  }) async {
    final json = await _api.post('/vendor/products', body: {
      'category_id': categoryId,
      'sku': sku.trim(),
      'name': name.trim(),
      'regular_price': regularPrice,
      if (salePrice != null && salePrice > 0) 'sale_price': salePrice,
      'stock_quantity': stockQuantity,
      'weight_grams': weightGrams,
      'package_weight_grams': weightGrams,
      'short_description': shortDescription.trim(),
      'country_of_origin': 'India',
    });
    return ProductItem.fromJson(json['product'] as Map<String, dynamic>);
  }

  Future<List<VendorOrderSummary>> fetchOrders() async {
    final json = await _api.get('/vendor/orders');
    return ((json['data'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(VendorOrderSummary.fromJson)
        .toList();
  }

  Future<void> updateOrderStatus({
    required int vendorOrderId,
    required String status,
  }) async {
    await _api.patch('/vendor/orders/$vendorOrderId/status', body: {'status': status});
  }
}
