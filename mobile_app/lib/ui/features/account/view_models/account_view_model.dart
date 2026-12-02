import 'package:flutter/foundation.dart';

import '../../../../data/repositories/customer_repository.dart';
import '../../../../domain/models/commerce_models.dart';

class AccountViewModel extends ChangeNotifier {
  AccountViewModel({required CustomerRepository customerRepository})
      : _repo = customerRepository;

  final CustomerRepository _repo;

  bool _loading = false;
  bool get loading => _loading;

  List<CustomerOrder> _orders = const [];
  List<CustomerOrder> get orders => _orders;

  WalletSummary _wallet = const WalletSummary();
  WalletSummary get wallet => _wallet;

  Future<void> loadAll() async {
    _loading = true;
    notifyListeners();
    try {
      final results = await Future.wait([
        _repo.fetchOrders(),
        _repo.fetchWallet().catchError((_) => const WalletSummary()),
      ]);
      _orders = results[0] as List<CustomerOrder>;
      _wallet = results[1] as WalletSummary;
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  Future<void> cancelOrder(int orderId) async {
    await _repo.cancelOrder(orderId);
    await loadAll();
  }

  Future<({String message, int addedCount, List<String> skippedItems, CartSummary cart})> reorderOrder(
    int orderId, {
    int? vendorOrderId,
  }) {
    return _repo.reorderOrder(orderId, vendorOrderId: vendorOrderId);
  }

  Future<void> requestReturn({
    required int vendorOrderId,
    required String reason,
  }) async {
    await _repo.requestReturn(vendorOrderId: vendorOrderId, reason: reason);
    await loadAll();
  }
}
