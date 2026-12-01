import '../../config/app_config.dart';
import 'marketplace_models.dart';

/// Deterministic Vendor pricing & compliance calculator matching backend rules:
/// - Website Sale Price = Selling Price + Shipping Allocation + Admin Commission
/// - Website Sale Price must never exceed Regular MRP
/// - Product weight capped at [maxWeightKg] (default 6.0 kg = 6,000 g)
/// - Vendor receives Selling Price as Bank Transfer Amount; post-dispatch customer
///   returns deduct fixed [returnFixedDeduction] (default ₹157).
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
    final sellerBase = (salePrice != null && salePrice > 0 && salePrice < regularMrp)
        ? salePrice
        : regularMrp;
    final pct = platform.platformPricePercent + platform.platformCommissionPercent;
    final shippingAddon = platform.includeShippingInWebsitePrice ? platform.standardShippingFee : 0.0;
    final flat = platform.platformPriceFlat + shippingAddon;
    final addon = (sellerBase * (pct / 100.0)) + flat;
    final websitePrice = double.parse((sellerBase + addon).toStringAsFixed(2));

    return VendorPricingPreview(
      sellerPrice: sellerBase,
      mrp: regularMrp,
      platformAddon: double.parse(addon.toStringAsFixed(2)),
      websiteSalePrice: websitePrice,
      exceedsMrp: regularMrp > 0 && websitePrice > regularMrp,
      bankTransferAmount: sellerBase,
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
  });

  final int productCount;
  final int ordersCount;
  final int pendingOrdersCount;
  final double totalSales;
  final double returnDeductions;

  factory VendorDashboardStats.fromJson(Map<String, dynamic> json) {
    return VendorDashboardStats(
      productCount: parseInt(json['product_count']),
      ordersCount: parseInt(json['orders_count']),
      pendingOrdersCount: parseInt(json['pending_orders_count']),
      totalSales: parseDouble(json['total_sales']),
      returnDeductions: parseDouble(json['return_deductions']),
    );
  }
}
