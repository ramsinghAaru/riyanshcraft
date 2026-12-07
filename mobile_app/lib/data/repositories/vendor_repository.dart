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

  Future<List<ProductItem>> fetchProducts() async {
    final json = await _api.get('/vendor/products');
    return ((json['data'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(ProductItem.fromJson)
        .toList();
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
