import '../../config/app_config.dart';
import 'marketplace_models.dart';

/// Deterministic Vendor pricing & compliance calculator matching backend rules:
/// - Vendor enters Regular MRP and Platform Sale Price (< Regular MRP)
/// - Website Sale Price = Platform Sale Price
/// - Commission + Shipping Allocation are deducted from Sale Price to compute Bank Transfer Amount
/// - Product weight capped at [maxWeightKg] (default 6.0 kg = 6,000 g)
/// - Post-dispatch customer returns deduct fixed [returnFixedDeduction] (default ₹157).
class VendorPricingPreview {
  const VendorPricingPreview({
    required this.sellerPrice,
    required this.mrp,
    required this.platformAddon,
    required this.websiteSalePrice,
    required this.exceedsMrp,
    required this.bankTransferAmount,
    required this.fixedReturnDeduction,
  });

  final double sellerPrice;
  final double mrp;
  final double platformAddon;
  final double websiteSalePrice;
  final bool exceedsMrp;
  final double bankTransferAmount;
  final double fixedReturnDeduction;

  static VendorPricingPreview calculate({
    required double regularMrp,
    double? salePrice,
    required PlatformConfig platform,
  }) {
    final platformSale = (salePrice != null && salePrice > 0 && salePrice < regularMrp)
        ? salePrice
        : regularMrp;
    final pct = platform.platformPricePercent + platform.platformCommissionPercent;
    final shippingDeduction = platform.includeShippingInWebsitePrice ? platform.standardShippingFee : 0.0;
    final flat = platform.platformPriceFlat + shippingDeduction;
    final rawDeduction = (platformSale * (pct / 100.0)) + flat;
    final deduction = rawDeduction > platformSale ? platformSale : rawDeduction;
    final bankTransfer = double.parse((platformSale - deduction).clamp(0.0, platformSale).toStringAsFixed(2));

    return VendorPricingPreview(
      sellerPrice: platformSale,
      mrp: regularMrp,
      platformAddon: double.parse(deduction.toStringAsFixed(2)),
      websiteSalePrice: double.parse(platformSale.toStringAsFixed(2)),
      exceedsMrp: salePrice != null && salePrice >= regularMrp,
      bankTransferAmount: bankTransfer,
      fixedReturnDeduction: platform.returnFixedPayoutDeduction,
    );
  }

  static bool isWeightWithinLimit({
    required double weightGrams,
    double maxWeightKg = 6.0,
  }) {
    return weightGrams > 0 && weightGrams <= (maxWeightKg * 1000.0);
  }
}

class VendorDashboardStats {
  const VendorDashboardStats({
    this.productCount = 0,
    this.ordersCount = 0,
    this.pendingOrdersCount = 0,
    this.totalSales = 0.0,
    this.returnDeductions = 0.0,
    this.totalViews = 0,
    this.productViews = 0,
    this.shopViews = 0,
    this.totalLikes = 0,
    this.productLikes = 0,
    this.shopLikes = 0,
    this.totalReviews = 0,
    this.avgRating = 0.0,
  });

  final int productCount;
  final int ordersCount;
  final int pendingOrdersCount;
  final double totalSales;
  final double returnDeductions;
  final int totalViews;
  final int productViews;
  final int shopViews;
  final int totalLikes;
  final int productLikes;
  final int shopLikes;
  final int totalReviews;
  final double avgRating;

  factory VendorDashboardStats.fromJson(Map<String, dynamic> json) {
    return VendorDashboardStats(
      productCount: parseInt(json['product_count']),
      ordersCount: parseInt(json['orders_count']),
      pendingOrdersCount: parseInt(json['pending_orders_count']),
      totalSales: parseDouble(json['total_sales']),
      returnDeductions: parseDouble(json['return_deductions']),
      totalViews: parseInt(json['total_views']),
      productViews: parseInt(json['product_views']),
      shopViews: parseInt(json['shop_views']),
      totalLikes: parseInt(json['total_likes']),
      productLikes: parseInt(json['product_likes']),
      shopLikes: parseInt(json['shop_likes']),
      totalReviews: parseInt(json['total_reviews']),
      avgRating: parseDouble(json['avg_rating']),
    );
  }
}

class VendorAnalyticsBundle {
  const VendorAnalyticsBundle({
    required this.stats,
    this.dailySeries = const [],
    this.topProducts = const [],
    this.reviews = const [],
  });

  final VendorDashboardStats stats;
  final List<EngagementPoint> dailySeries;
  final List<ProductItem> topProducts;
  final List<ReviewItem> reviews;

  factory VendorAnalyticsBundle.fromJson(Map<String, dynamic> json) {
    final summary = (json['summary'] as Map<String, dynamic>?) ?? const <String, dynamic>{};
    return VendorAnalyticsBundle(
      stats: VendorDashboardStats.fromJson(summary),
      dailySeries: ((json['daily_series'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(EngagementPoint.fromJson)
          .toList(),
      topProducts: ((json['top_products'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ProductItem.fromJson)
          .toList(),
      reviews: ((json['reviews'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ReviewItem.fromJson)
          .toList(),
    );
  }
}
