import '../../config/app_config.dart';
import '../../domain/models/app_user.dart';
import '../../domain/models/commerce_models.dart';
import '../../domain/models/marketplace_models.dart';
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
    String? addressLine2,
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
      if (addressLine2 != null && addressLine2.trim().isNotEmpty)
        'address_line_2': addressLine2.trim(),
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

  Future<Map<String, dynamic>> verifyOrderPayment({
    required int orderId,
    required String cashfreeOrderId,
    String? cashfreePaymentId,
  }) {
    return _api.post('/customer/orders/$orderId/verify-payment', body: {
      'cashfree_order_id': cashfreeOrderId,
      if (cashfreePaymentId != null && cashfreePaymentId.isNotEmpty) 'cashfree_payment_id': cashfreePaymentId,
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

  Future<OrderInvoice> fetchOrderInvoice(int orderId) async {
    final json = await _api.get('/customer/orders/$orderId/invoice');
    return OrderInvoice.fromJson((json['invoice'] as Map<String, dynamic>?) ?? const {});
  }

  Future<({String message, int addedCount, List<String> skippedItems, CartSummary cart})> reorderOrder(
    int orderId, {
    int? vendorOrderId,
  }) async {
    final json = await _api.post('/customer/orders/$orderId/reorder', body: {
      if (vendorOrderId != null) 'vendor_order_id': vendorOrderId,
    });
    return (
      message: (json['message'] ?? 'Items added to bag.').toString(),
      addedCount: ((json['added_count'] as num?) ?? 0).toInt(),
      skippedItems: ((json['skipped_items'] as List<dynamic>?) ?? const [])
          .map((e) => e.toString())
          .toList(),
      cart: CartSummary.fromJson(json),
    );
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

  Future<List<ProductItem>> fetchWishlist() async {
    final json = await _api.get('/customer/wishlist');
    final raw = (json['wishlist'] as List<dynamic>?) ?? const [];
    final items = <ProductItem>[];
    for (final entry in raw) {
      if (entry is Map<String, dynamic> && entry['product'] is Map<String, dynamic>) {
        items.add(ProductItem.fromJson(entry['product'] as Map<String, dynamic>));
      }
    }
    return items;
  }

  Future<bool> toggleWishlist(int productId) async {
    final json = await _api.post('/customer/wishlist/toggle', body: {
      'product_id': productId,
    });
    return json['wishlisted'] == true;
  }

  Future<({ReviewItem review, double ratingAvg, int ratingCount})> submitProductReview({
    required int productId,
    required int rating,
    String? title,
    String? comment,
  }) async {
    final json = await _api.post('/customer/products/$productId/reviews', body: {
      'rating': rating,
      if (title != null && title.trim().isNotEmpty) 'title': title.trim(),
      if (comment != null && comment.trim().isNotEmpty) 'comment': comment.trim(),
    });
    return (
      review: ReviewItem.fromJson((json['review'] as Map<String, dynamic>?) ?? const {}),
      ratingAvg: parseDouble(json['product_rating_avg']),
      ratingCount: parseInt(json['product_rating_count']),
    );
  }

  Future<({bool liked, int likesCount, String message})> toggleShopLike(int shopId) async {
    final json = await _api.post('/customer/shops/$shopId/like');
    return (
      liked: json['liked'] == true,
      likesCount: parseInt(json['likes_count']),
      message: (json['message'] ?? 'Updated shop like.').toString(),
    );
  }

  Future<({ReviewItem review, double ratingAvg, int ratingCount})> submitShopReview({
    required int shopId,
    required int rating,
    String? title,
    String? comment,
  }) async {
    final json = await _api.post('/customer/shops/$shopId/reviews', body: {
      'rating': rating,
      if (title != null && title.trim().isNotEmpty) 'title': title.trim(),
      if (comment != null && comment.trim().isNotEmpty) 'comment': comment.trim(),
    });
    return (
      review: ReviewItem.fromJson((json['review'] as Map<String, dynamic>?) ?? const {}),
      ratingAvg: parseDouble(json['rating_avg']),
      ratingCount: parseInt(json['rating_count']),
    );
  }
}
