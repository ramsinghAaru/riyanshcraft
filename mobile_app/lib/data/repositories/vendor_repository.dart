import '../../domain/models/commerce_models.dart';
import '../../domain/models/marketplace_models.dart';
import '../../domain/models/vendor_models.dart';
import '../services/api_client.dart';

class VendorRepository {
  VendorRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<({VendorDashboardStats stats, List<VendorOrderSummary> recentOrders, List<EngagementPoint> engagementSeries})> fetchOverview() async {
    final json = await _api.get('/vendor/dashboard');
    final stats = VendorDashboardStats.fromJson(
      (json['stats'] as Map<String, dynamic>?) ?? const <String, dynamic>{},
    );
    final recent = ((json['recent_orders'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(VendorOrderSummary.fromJson)
        .toList();
    final series = ((json['engagement_series'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(EngagementPoint.fromJson)
        .toList();
    return (stats: stats, recentOrders: recent, engagementSeries: series);
  }

  Future<VendorAnalyticsBundle> fetchAnalytics({int days = 14}) async {
    final json = await _api.get('/vendor/analytics', query: {'days': days.toString()});
    return VendorAnalyticsBundle.fromJson(json);
  }

  Future<ReviewItem> replyToReview({
    required int reviewId,
    required String vendorReply,
  }) async {
    final json = await _api.post('/vendor/reviews/$reviewId/reply', body: {
      'vendor_reply': vendorReply.trim(),
    });
    return ReviewItem.fromJson((json['review'] as Map<String, dynamic>?) ?? const {});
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
