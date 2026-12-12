import 'package:flutter/foundation.dart';

import '../../../../data/repositories/customer_repository.dart';
import '../../../../domain/models/app_user.dart';
import '../../../../domain/models/commerce_models.dart';

class CartViewModel extends ChangeNotifier {
  CartViewModel({required CustomerRepository customerRepository})
      : _repo = customerRepository;

  final CustomerRepository _repo;

  bool _loading = false;
  bool get loading => _loading;

  bool _checkingOut = false;
  bool get checkingOut => _checkingOut;

  List<CustomerAddress> _addresses = const [];
  List<CustomerAddress> get addresses => _addresses;

  int? _selectedAddressId;
  int? get selectedAddressId => _selectedAddressId;

  WalletSummary _wallet = const WalletSummary();
  WalletSummary get wallet => _wallet;

  String _paymentMethod = 'cashfree';
  String get paymentMethod => _paymentMethod;

  bool _useWallet = false;
  bool get useWallet => _useWallet;

  String _couponCode = '';
  String get couponCode => _couponCode;

  Map<String, dynamic>? _quoteData;
  Map<String, dynamic>? get quoteData => _quoteData;

  Future<void> loadAll() async {
    _loading = true;
    notifyListeners();
    try {
      final results = await Future.wait([
        _repo.fetchAddresses(),
        _repo.fetchWallet().catchError((_) => const WalletSummary()),
      ]);
      _addresses = results[0] as List<CustomerAddress>;
      _wallet = results[1] as WalletSummary;
      if (_addresses.isNotEmpty) {
        final defaults = _addresses.where((a) => a.isDefault);
        final preferred = defaults.isNotEmpty ? defaults.first : _addresses.first;
        _selectedAddressId ??= preferred.id;
        await refreshQuote();
      }
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  void setPaymentMethod(String method) {
    _paymentMethod = method;
    notifyListeners();
    refreshQuote();
  }

  void setSelectedAddress(int id) {
    _selectedAddressId = id;
    notifyListeners();
    refreshQuote();
  }

  void setUseWallet(bool val) {
    _useWallet = val;
    notifyListeners();
  }

  void setCouponCode(String code) {
    _couponCode = code;
    notifyListeners();
  }

  Future<void> refreshQuote() async {
    if (_selectedAddressId == null) return;
    try {
      _quoteData = await _repo.fetchShippingQuotes(
        addressId: _selectedAddressId!,
        paymentMethod: _paymentMethod,
      );
      notifyListeners();
    } catch (_) {
      // Non-fatal
    }
  }

  Future<void> addAddress({
    required String recipientName,
    required String phone,
    required String addressLine1,
    String? addressLine2,
    required String city,
    required String state,
    required String pincode,
  }) async {
    final created = await _repo.createAddress(
      recipientName: recipientName,
      phone: phone,
      addressLine1: addressLine1,
      addressLine2: addressLine2,
      city: city,
      state: state,
      pincode: pincode,
    );
    _addresses = [created, ..._addresses];
    _selectedAddressId = created.id;
    notifyListeners();
    await refreshQuote();
  }

  Future<Map<String, dynamic>> placeOrder() async {
    if (_selectedAddressId == null) {
      throw Exception('Please add or select a delivery address first.');
    }
    _checkingOut = true;
    notifyListeners();
    try {
      return await _repo.checkout(
        addressId: _selectedAddressId!,
        paymentMethod: _paymentMethod,
        couponCode: _couponCode,
        useWallet: _useWallet,
      );
    } finally {
      _checkingOut = false;
      notifyListeners();
    }
  }

  Future<Map<String, dynamic>> verifyOrderPayment({
    required int orderId,
    required String cashfreeOrderId,
    String? cashfreePaymentId,
  }) async {
    _checkingOut = true;
    notifyListeners();
    try {
      return await _repo.verifyOrderPayment(
        orderId: orderId,
        cashfreeOrderId: cashfreeOrderId,
        cashfreePaymentId: cashfreePaymentId,
      );
    } finally {
      _checkingOut = false;
      notifyListeners();
    }
  }
}
