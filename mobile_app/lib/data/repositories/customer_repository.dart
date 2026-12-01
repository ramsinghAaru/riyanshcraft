import '../../domain/models/app_user.dart';
import '../../domain/models/commerce_models.dart';
import '../services/api_client.dart';

class CustomerRepository {
  CustomerRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<CartSummary> fetchCart() async {
    final json = await _api.get('/customer/cart');
    return CartSummary.fromJson(json);
  }

  Future<CartSummary> addToCart({
    required int productId,
    int? variantId,
    int quantity = 1,
    String? customNote,
  }) async {
    final json = await _api.post('/customer/cart', body: {
      'product_id': productId,
      if (variantId != null) 'product_variant_id': variantId,
      'quantity': quantity,
      if (customNote != null && customNote.trim().isNotEmpty) 'custom_note': customNote.trim(),
    });
    return CartSummary.fromJson(json);
  }

  Future<CartSummary> updateCartItem({
    required int cartItemId,
    required int quantity,
  }) async {
    final json = await _api.patch('/customer/cart/items/$cartItemId', body: {
      'quantity': quantity,
    });
    return CartSummary.fromJson(json);
  }

  Future<CartSummary> removeCartItem(int cartItemId) async {
    final json = await _api.delete('/customer/cart/items/$cartItemId');
    return CartSummary.fromJson(json);
  }

  Future<List<CustomerAddress>> fetchAddresses() async {
    final json = await _api.get('/customer/addresses');
    return ((json['addresses'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(CustomerAddress.fromJson)
        .toList();
  }

  Future<CustomerAddress> createAddress({
    required String recipientName,
    required String phone,
    required String addressLine1,
    required String city,
    required String state,
    required String pincode,
    String label = 'Home',
    bool isDefault = true,
  }) async {
    final json = await _api.post('/customer/addresses', body: {
      'label': label,
      'recipient_name': recipientName.trim(),
      'phone': phone.trim(),
      'address_line_1': addressLine1.trim(),
      'city': city.trim(),
      'state': state.trim(),
      'pincode': pincode.trim(),
      'is_default': isDefault,
    });
    return CustomerAddress.fromJson(json['address'] as Map<String, dynamic>);
  }

  Future<Map<String, dynamic>> fetchShippingQuotes({
    required int addressId,
    required String paymentMethod,
  }) {
    return _api.post('/customer/shipping-quotes', body: {
      'address_id': addressId,
      'payment_method': paymentMethod,
    });
  }

  Future<Map<String, dynamic>> checkout({
    required int addressId,
    required String paymentMethod,
    String? couponCode,
    bool useWallet = false,
  }) {
    return _api.post('/customer/checkout', body: {
      'address_id': addressId,
      'payment_method': paymentMethod,
      'shipping_method': 'standard',
      if (couponCode != null && couponCode.trim().isNotEmpty) 'coupon_code': couponCode.trim(),
      'use_wallet': useWallet,
    });
  }

  Future<List<CustomerOrder>> fetchOrders() async {
    final json = await _api.get('/customer/orders');
    return ((json['data'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(CustomerOrder.fromJson)
        .toList();
  }

  Future<void> cancelOrder(int orderId) async {
    await _api.post('/customer/orders/$orderId/cancel');
  }

  Future<void> requestReturn({
    required int vendorOrderId,
    required String reason,
  }) async {
    await _api.post('/customer/orders/$vendorOrderId/return-request', body: {
      'reason': reason.trim(),
    });
  }

  Future<WalletSummary> fetchWallet() async {
    final json = await _api.get('/customer/wallet');
    return WalletSummary.fromJson(json);
  }

  Future<bool> toggleWishlist(int productId) async {
    final json = await _api.post('/customer/wishlist/toggle', body: {
      'product_id': productId,
    });
    return json['wishlisted'] == true;
  }
}
