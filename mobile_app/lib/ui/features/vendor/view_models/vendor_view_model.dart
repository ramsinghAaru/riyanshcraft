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

  Future<void> loadAll({required bool isApproved}) async {
    _loading = true;
    notifyListeners();
    try {
      final overview = await _repo.fetchOverview();
      _stats = overview.stats;
      _orders = overview.recentOrders;
      if (isApproved) {
        final results = await Future.wait([
          _repo.fetchProducts(),
          _repo.fetchOrders(),
        ]);
        _products = results[0] as List<ProductItem>;
        _orders = results[1] as List<VendorOrderSummary>;
      }
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  Future<void> updateOrderStatus(int vendorOrderId, String status) async {
    await _repo.updateOrderStatus(vendorOrderId: vendorOrderId, status: status);
    _orders = await _repo.fetchOrders();
    notifyListeners();
  }
}
