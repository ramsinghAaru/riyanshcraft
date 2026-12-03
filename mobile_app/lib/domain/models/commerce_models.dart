import '../../config/app_config.dart';
import 'marketplace_models.dart';

class CartLineItem {
  const CartLineItem({
    required this.id,
    required this.productId,
    this.productVariantId,
    required this.quantity,
    required this.unitPrice,
    required this.lineTotal,
    this.customNote,
    this.product,
    this.variant,
  });

  final int id;
  final int productId;
  final int? productVariantId;
  final int quantity;
  final double unitPrice;
  final double lineTotal;
  final String? customNote;
  final ProductItem? product;
  final ProductVariant? variant;

  factory CartLineItem.fromJson(Map<String, dynamic> json) {
    return CartLineItem(
      id: parseInt(json['id']),
      productId: parseInt(json['product_id']),
      productVariantId: json['product_variant_id'] != null
          ? parseInt(json['product_variant_id'])
          : null,
      quantity: parseInt(json['quantity'], 1),
      unitPrice: parseDouble(json['unit_price']),
      lineTotal: parseDouble(json['line_total']),
      customNote: json['custom_note']?.toString(),
      product: json['product'] is Map<String, dynamic>
          ? ProductItem.fromJson(json['product'] as Map<String, dynamic>)
          : null,
      variant: json['variant'] is Map<String, dynamic>
          ? ProductVariant.fromJson(json['variant'] as Map<String, dynamic>)
          : null,
    );
  }
}

class CartSummary {
  const CartSummary({
    this.items = const [],
    this.itemCount = 0,
    this.subtotal = 0.0,
  });

  final List<CartLineItem> items;
  final int itemCount;
  final double subtotal;

  factory CartSummary.fromJson(Map<String, dynamic> json) {
    final rawItems = (json['items'] as List<dynamic>?) ?? const [];
    return CartSummary(
      items: rawItems
          .whereType<Map<String, dynamic>>()
          .map(CartLineItem.fromJson)
          .toList(),
      itemCount: parseInt(json['item_count']),
      subtotal: parseDouble(json['subtotal']),
    );
  }
}

class OrderItemSummary {
  const OrderItemSummary({
    required this.id,
    required this.productName,
    required this.quantity,
    required this.lineTotal,
    this.productId,
    this.productSlug,
    this.variantName,
    this.imagePath,
    this.unitPrice = 0.0,
  });

  final int id;
  final int? productId;
  final String? productSlug;
  final String productName;
  final String? variantName;
  final String? imagePath;
  final int quantity;
  final double unitPrice;
  final double lineTotal;

  String get imageUrl => AppConfig.resolveMediaUrl(imagePath);

  factory OrderItemSummary.fromJson(Map<String, dynamic> json) {
    final product = json['product'] as Map<String, dynamic>?;
    return OrderItemSummary(
      id: parseInt(json['id']),
      productId: json['product_id'] != null ? parseInt(json['product_id']) : null,
      productSlug: product?['slug']?.toString(),
      productName: (json['product_name'] ?? product?['name'] ?? 'Craft Item').toString(),
      variantName: json['variant_name']?.toString(),
      imagePath: json['image_path']?.toString(),
      quantity: parseInt(json['quantity'], 1),
      unitPrice: parseDouble(json['unit_price']),
      lineTotal: parseDouble(json['line_total']),
    );
  }
}

class VendorOrderSummary {
  const VendorOrderSummary({
    required this.id,
    required this.subOrderNumber,
    required this.status,
    this.shopName,
    this.courierName,
    this.trackingNumber,
    this.shipmentStatus,
    this.subtotal = 0.0,
    this.vendorNetAmount = 0.0,
    this.returnPayoutDeduction = 0.0,
    this.createdAt,
    this.items = const [],
  });

  final int id;
  final String subOrderNumber;
  final String status;
  final String? shopName;
  final String? courierName;
  final String? trackingNumber;
  final String? shipmentStatus;
  final double subtotal;
  final double vendorNetAmount;
  final double returnPayoutDeduction;
  final String? createdAt;
  final List<OrderItemSummary> items;

  static const List<String> stageLabels = [
    'Placed',
    'Confirmed',
    'Packed',
    'Shipped',
    'Transit',
    'Delivered',
  ];

  int get stepIndex {
    final s = status.toLowerCase();
    final sh = (shipmentStatus ?? '').toLowerCase();
    if (s == 'delivered' || sh == 'delivered') return 5;
    if (sh == 'in_transit' || sh == 'out_for_delivery') return 4;
    if (s == 'shipped' || sh == 'shipped' || sh == 'picked_up') return 3;
    if (s == 'processing' || sh == 'packed') return 2;
    if (s == 'confirmed') return 1;
    return 0;
  }

  factory VendorOrderSummary.fromJson(Map<String, dynamic> json) {
    final shop = json['shop'] as Map<String, dynamic>?;
    final shipment = json['shipment'] as Map<String, dynamic>?;
    final rawItems = (json['items'] as List<dynamic>?) ?? const [];
    return VendorOrderSummary(
      id: parseInt(json['id']),
      subOrderNumber: (json['sub_order_number'] ?? '').toString(),
      status: (json['status'] ?? 'pending').toString(),
      shopName: shop?['name']?.toString(),
      courierName: shipment?['courier_name']?.toString(),
      trackingNumber: shipment?['tracking_number']?.toString(),
      shipmentStatus: shipment?['status']?.toString(),
      subtotal: parseDouble(json['subtotal']),
      vendorNetAmount: parseDouble(json['vendor_net_amount']),
      returnPayoutDeduction: parseDouble(json['return_payout_deduction']),
      createdAt: json['created_at']?.toString(),
      items: rawItems
          .whereType<Map<String, dynamic>>()
          .map(OrderItemSummary.fromJson)
          .toList(),
    );
  }
}

class InvoiceLineItem {
  const InvoiceLineItem({
    required this.description,
    this.sku = '',
    this.hsnCode = '4420',
    this.vendorGstin = '',
    this.quantity = 1,
    this.unitPrice = 0.0,
    this.gstPercent = 5.0,
    this.taxableValue = 0.0,
    this.gstAmount = 0.0,
    this.total = 0.0,
  });

  final String description;
  final String sku;
  final String hsnCode;
  final String vendorGstin;
  final int quantity;
  final double unitPrice;
  final double gstPercent;
  final double taxableValue;
  final double gstAmount;
  final double total;

  factory InvoiceLineItem.fromJson(Map<String, dynamic> json) {
    return InvoiceLineItem(
      description: (json['description'] ?? 'Handcrafted Artifact').toString(),
      sku: (json['sku'] ?? '').toString(),
      hsnCode: (json['hsn_code'] ?? '4420').toString(),
      vendorGstin: (json['vendor_gstin'] ?? '').toString(),
      quantity: parseInt(json['quantity'], 1),
      unitPrice: parseDouble(json['unit_price']),
      gstPercent: parseDouble(json['gst_percent'], 5.0),
      taxableValue: parseDouble(json['taxable_value']),
      gstAmount: parseDouble(json['gst_amount']),
      total: parseDouble(json['total']),
    );
  }
}

class OrderInvoice {
  const OrderInvoice({
    required this.id,
    required this.invoiceNumber,
    this.issuerName = 'RIYANSH LIVING',
    this.issuerAddress = '',
    this.issuerPhone = '',
    this.billingName = '',
    this.billingAddress = '',
    this.subtotal = 0.0,
    this.discountAmount = 0.0,
    this.taxAmount = 0.0,
    this.totalAmount = 0.0,
    this.currency = 'INR',
    this.issuedAt,
    this.lineItems = const [],
  });

  final int id;
  final String invoiceNumber;
  final String issuerName;
  final String issuerAddress;
  final String issuerPhone;
  final String billingName;
  final String billingAddress;
  final double subtotal;
  final double discountAmount;
  final double taxAmount;
  final double totalAmount;
  final String currency;
  final String? issuedAt;
  final List<InvoiceLineItem> lineItems;

  factory OrderInvoice.fromJson(Map<String, dynamic> json) {
    final rawItems = (json['line_items'] as List<dynamic>?) ?? const [];
    return OrderInvoice(
      id: parseInt(json['id']),
      invoiceNumber: (json['invoice_number'] ?? '').toString(),
      issuerName: (json['issuer_name'] ?? 'RIYANSH LIVING').toString(),
      issuerAddress: (json['issuer_address'] ?? '').toString(),
      issuerPhone: (json['issuer_phone'] ?? '').toString(),
      billingName: (json['billing_name'] ?? '').toString(),
      billingAddress: (json['billing_address'] ?? '').toString(),
      subtotal: parseDouble(json['subtotal']),
      discountAmount: parseDouble(json['discount_amount']),
      taxAmount: parseDouble(json['tax_amount']),
      totalAmount: parseDouble(json['total_amount']),
      currency: (json['currency'] ?? 'INR').toString(),
      issuedAt: json['issued_at']?.toString(),
      lineItems: rawItems
          .whereType<Map<String, dynamic>>()
          .map(InvoiceLineItem.fromJson)
          .toList(),
    );
  }
}

class CustomerOrder {
  const CustomerOrder({
    required this.id,
    required this.orderNumber,
    required this.orderStatus,
    required this.paymentStatus,
    required this.paymentMethod,
    required this.grandTotal,
    this.shippingTotal = 0.0,
    this.onlinePaymentDiscount = 0.0,
    this.walletAmountUsed = 0.0,
    this.createdAt,
    this.vendorOrders = const [],
    this.invoices = const [],
  });

  final int id;
  final String orderNumber;
  final String orderStatus;
  final String paymentStatus;
  final String paymentMethod;
  final double grandTotal;
  final double shippingTotal;
  final double onlinePaymentDiscount;
  final double walletAmountUsed;
  final String? createdAt;
  final List<VendorOrderSummary> vendorOrders;
  final List<OrderInvoice> invoices;

  factory CustomerOrder.fromJson(Map<String, dynamic> json) {
    final rawVos = (json['vendor_orders'] as List<dynamic>?) ?? const [];
    final rawInv = (json['invoices'] as List<dynamic>?) ?? const [];
    return CustomerOrder(
      id: parseInt(json['id']),
      orderNumber: (json['order_number'] ?? '').toString(),
      orderStatus: (json['order_status'] ?? 'pending').toString(),
      paymentStatus: (json['payment_status'] ?? 'pending').toString(),
      paymentMethod: (json['payment_method'] ?? 'cod').toString(),
      grandTotal: parseDouble(json['grand_total']),
      shippingTotal: parseDouble(json['shipping_total']),
      onlinePaymentDiscount: parseDouble(json['online_payment_discount']),
      walletAmountUsed: parseDouble(json['wallet_amount_used']),
      createdAt: json['created_at']?.toString(),
      vendorOrders: rawVos
          .whereType<Map<String, dynamic>>()
          .map(VendorOrderSummary.fromJson)
          .toList(),
      invoices: rawInv
          .whereType<Map<String, dynamic>>()
          .map(OrderInvoice.fromJson)
          .toList(),
    );
  }
}

class WalletTransactionItem {
  const WalletTransactionItem({
    required this.id,
    required this.type,
    required this.amount,
    required this.description,
    this.createdAt,
  });

  final int id;
  final String type;
  final double amount;
  final String description;
  final String? createdAt;

  factory WalletTransactionItem.fromJson(Map<String, dynamic> json) {
    return WalletTransactionItem(
      id: parseInt(json['id']),
      type: (json['type'] ?? 'credit').toString(),
      amount: parseDouble(json['amount']),
      description: (json['description'] ?? json['source'] ?? '').toString(),
      createdAt: json['created_at']?.toString(),
    );
  }
}

class WalletSummary {
  const WalletSummary({
    this.walletBalance = 0.0,
    this.referralCode = '',
    this.referralBonusAmount = 100.0,
    this.transactions = const [],
  });

  final double walletBalance;
  final String referralCode;
  final double referralBonusAmount;
  final List<WalletTransactionItem> transactions;

  factory WalletSummary.fromJson(Map<String, dynamic> json) {
    final rawTx = (json['transactions'] as List<dynamic>?) ?? const [];
    return WalletSummary(
      walletBalance: parseDouble(json['wallet_balance']),
      referralCode: (json['referral_code'] ?? '').toString(),
      referralBonusAmount: parseDouble(json['referral_bonus_amount'], 100.0),
      transactions: rawTx
          .whereType<Map<String, dynamic>>()
          .map(WalletTransactionItem.fromJson)
          .toList(),
    );
  }
}
