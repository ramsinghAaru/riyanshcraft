import 'package:flutter/foundation.dart';

import '../../../../data/repositories/vendor_repository.dart';
import '../../../../domain/models/commerce_models.dart';
import '../../../../domain/models/marketplace_models.dart';
import '../../../../domain/models/vendor_models.dart';

class VendorViewModel extends ChangeNotifier {
  VendorViewModel({required VendorRepository vendorRepository})
      : _repo = vendorRepository;

  final VendorRepository _repo;

  bool _loading = false;
  bool get loading => _loading;

  VendorDashboardStats _stats = const VendorDashboardStats();
  VendorDashboardStats get stats => _stats;

  List<ProductItem> _products = const [];
  List<ProductItem> get products => _products;

  List<VendorOrderSummary> _orders = const [];
  List<VendorOrderSummary> get orders => _orders;

  List<EngagementPoint> _engagementSeries = const [];
  List<EngagementPoint> get engagementSeries => _engagementSeries;

  VendorAnalyticsBundle? _analytics;
  VendorAnalyticsBundle? get analytics => _analytics;

  int _days = 14;
  int get days => _days;

  Future<void> loadAll({required bool isApproved}) async {
    _loading = true;
    notifyListeners();
    try {
      final overview = await _repo.fetchOverview();
      _stats = overview.stats;
      _orders = overview.recentOrders;
      _engagementSeries = overview.engagementSeries;
      if (isApproved) {
        final results = await Future.wait([
          _repo.fetchProducts(),
          _repo.fetchOrders(),
        ]);
        _products = results[0] as List<ProductItem>;
        _orders = results[1] as List<VendorOrderSummary>;
      }
      await loadAnalytics(silent: true);
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  Future<void> loadAnalytics({int? days, bool silent = false}) async {
    if (days != null) {
      _days = days;
    }
    try {
      final bundle = await _repo.fetchAnalytics(days: _days);
      _analytics = bundle;
      _engagementSeries = bundle.dailySeries;
      if (!silent) notifyListeners();
    } catch (_) {
      // Non-fatal if analytics endpoint unavailable in unapproved/offline state
    }
  }

  Future<void> replyToReview(int reviewId, String reply) async {
    final updated = await _repo.replyToReview(reviewId: reviewId, vendorReply: reply);
    if (_analytics != null) {
      final updatedReviews = _analytics!.reviews
          .map((r) => r.id == updated.id ? updated : r)
          .toList();
      _analytics = VendorAnalyticsBundle(
        stats: _analytics!.stats,
        dailySeries: _analytics!.dailySeries,
        topProducts: _analytics!.topProducts,
        reviews: updatedReviews,
      );
      notifyListeners();
    }
  }

  Future<void> updateOrderStatus(int vendorOrderId, String status) async {
    await _repo.updateOrderStatus(vendorOrderId: vendorOrderId, status: status);
    _orders = await _repo.fetchOrders();
    notifyListeners();
  }
}
