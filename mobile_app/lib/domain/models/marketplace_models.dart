import '../../config/app_config.dart';

class PlatformConfig {
  const PlatformConfig({
    this.marketplaceName = 'RIYANSH LIVING',
    this.tagline = 'HOME DECOR • WOODEN CRAFTS • HANDMADE',
    this.headerBrandSubtitle = 'Handmade Indian Atelier',
    this.searchPlaceholder = 'Search heirloom woodwork, macrame tapestries, verified artisans...',
    this.homeHeroHeading = 'Handcrafted Warmth for Mindful Homes',
    this.homeProvenanceLabel = 'Craft Provenance',
    this.homeProvenanceTitle = 'Solid Sheesham & 4mm Cotton Cord',
    this.ownerCompany = 'RIYANSH TECH SOLUTIONS',
    this.supportEmail = 'support@anubhavorbit.co.in',
    this.adminAddress = '14 Ahirkhedi, Hawabangla, Indore',
    this.includeShippingInWebsitePrice = true,
    this.standardShippingFee = 70.0,
    this.platformPriceFlat = 0.0,
    this.platformPricePercent = 0.0,
    this.platformCommissionPercent = 0.0,
    this.maxVendorProductWeightKg = 6.0,
    this.returnFixedPayoutDeduction = 157.0,
    this.onlinePaymentDiscountPercent = 5.0,
    this.onlinePaymentDiscountMax = 500.0,
    this.referralBonusAmount = 100.0,
  });

  final String marketplaceName;
  final String tagline;
  final String headerBrandSubtitle;
  final String searchPlaceholder;
  final String homeHeroHeading;
  final String homeProvenanceLabel;
  final String homeProvenanceTitle;
  final String ownerCompany;
  final String supportEmail;
  final String adminAddress;
  final bool includeShippingInWebsitePrice;
  final double standardShippingFee;
  final double platformPriceFlat;
  final double platformPricePercent;
  final double platformCommissionPercent;
  final double maxVendorProductWeightKg;
  final double returnFixedPayoutDeduction;
  final double onlinePaymentDiscountPercent;
  final double onlinePaymentDiscountMax;
  final double referralBonusAmount;

  factory PlatformConfig.fromJson(Map<String, dynamic>? json) {
    if (json == null) return const PlatformConfig();
    return PlatformConfig(
      marketplaceName: (json['marketplace_name'] ?? 'RIYANSH LIVING').toString(),
      tagline: (json['tagline'] ?? 'HOME DECOR • WOODEN CRAFTS • HANDMADE').toString(),
      headerBrandSubtitle: (json['header_brand_subtitle'] ?? 'Handmade Indian Atelier').toString(),
      searchPlaceholder: (json['search_placeholder'] ?? 'Search heirloom woodwork, macrame tapestries, verified artisans...').toString(),
      homeHeroHeading: (json['home_hero_heading'] ?? 'Handcrafted Warmth for Mindful Homes').toString(),
      homeProvenanceLabel: (json['home_provenance_label'] ?? 'Craft Provenance').toString(),
      homeProvenanceTitle: (json['home_provenance_title'] ?? 'Solid Sheesham & 4mm Cotton Cord').toString(),
      ownerCompany: (json['owner_company'] ?? 'RIYANSH TECH SOLUTIONS').toString(),
      supportEmail: (json['support_email'] ?? 'support@anubhavorbit.co.in').toString(),
      adminAddress: (json['admin_address'] ?? '14 Ahirkhedi, Hawabangla, Indore').toString(),
      includeShippingInWebsitePrice: parseBool(json['include_shipping_in_website_price'], true),
      standardShippingFee: parseDouble(json['standard_shipping_fee'], 70.0),
      platformPriceFlat: parseDouble(json['platform_price_flat'], 0.0),
      platformPricePercent: parseDouble(json['platform_price_percent'], 0.0),
      platformCommissionPercent: parseDouble(json['platform_commission_percent'], 0.0),
      maxVendorProductWeightKg: parseDouble(json['max_vendor_product_weight_kg'], 6.0),
      returnFixedPayoutDeduction: parseDouble(json['return_fixed_payout_deduction'], 157.0),
      onlinePaymentDiscountPercent: parseDouble(json['online_payment_discount_percent'], 5.0),
      onlinePaymentDiscountMax: parseDouble(json['online_payment_discount_max'], 500.0),
      referralBonusAmount: parseDouble(json['referral_bonus_amount'], 100.0),
    );
  }
}

class CategoryItem {
  const CategoryItem({
    required this.id,
    required this.name,
    required this.slug,
    this.description,
    this.imagePath,
    this.parentName,
    this.children = const [],
  });

  final int id;
  final String name;
  final String slug;
  final String? description;
  final String? imagePath;
  final String? parentName;
  final List<CategoryItem> children;

  factory CategoryItem.fromJson(Map<String, dynamic> json) {
    final rawChildren = (json['children'] as List<dynamic>?) ?? const [];
    final parentMap = json['parent'];
    return CategoryItem(
      id: parseInt(json['id']),
      name: (json['name'] ?? '').toString(),
      slug: (json['slug'] ?? '').toString(),
      description: json['description']?.toString(),
      imagePath: json['image_path']?.toString(),
      parentName: parentMap is Map<String, dynamic> ? parentMap['name']?.toString() : null,
      children: rawChildren
          .whereType<Map<String, dynamic>>()
          .map(CategoryItem.fromJson)
          .toList(),
    );
  }
}

class CategoryProductSection {
  const CategoryProductSection({
    required this.category,
    required this.products,
  });

  final CategoryItem category;
  final List<ProductItem> products;

  factory CategoryProductSection.fromJson(Map<String, dynamic> json) {
    final rawProducts = (json['products'] as List<dynamic>?) ?? const [];
    return CategoryProductSection(
      category: CategoryItem.fromJson((json['category'] as Map<String, dynamic>?) ?? const {}),
      products: rawProducts
          .whereType<Map<String, dynamic>>()
          .map(ProductItem.fromJson)
          .toList(),
    );
  }
}

class ShopItem {
  const ShopItem({
    required this.id,
    required this.name,
    required this.slug,
    this.tagline,
    this.description,
    this.logoPath,
    this.city,
    this.state,
    this.pincode,
    this.ratingAvg = 0.0,
    this.ratingCount = 0,
    this.productsCount = 0,
    this.viewsCount = 0,
    this.likesCount = 0,
    this.isLiked = false,
  });

  final int id;
  final String name;
  final String slug;
  final String? tagline;
  final String? description;
  final String? logoPath;
  final String? city;
  final String? state;
  final String? pincode;
  final double ratingAvg;
  final int ratingCount;
  final int productsCount;
  final int viewsCount;
  final int likesCount;
  final bool isLiked;

  String get locationLabel =>
      [city, state].where((e) => e != null && e.trim().isNotEmpty).join(', ');

  factory ShopItem.fromJson(Map<String, dynamic> json) {
    return ShopItem(
      id: parseInt(json['id']),
      name: (json['name'] ?? '').toString(),
      slug: (json['slug'] ?? '').toString(),
      tagline: json['tagline']?.toString(),
      description: json['description']?.toString(),
      logoPath: json['logo_path']?.toString(),
      city: json['city']?.toString(),
      state: json['state']?.toString(),
      pincode: json['pincode']?.toString(),
      ratingAvg: parseDouble(json['rating_avg']),
      ratingCount: parseInt(json['rating_count']),
      productsCount: parseInt(json['products_count']),
      viewsCount: parseInt(json['views_count']),
      likesCount: parseInt(json['likes_count']),
      isLiked: parseBool(json['is_liked']),
    );
  }
}

class ProductVariant {
  const ProductVariant({
    required this.id,
    required this.name,
    this.priceAdjustment = 0.0,
    this.stockQuantity = 0,
    this.isActive = true,
  });

  final int id;
  final String name;
  final double priceAdjustment;
  final int stockQuantity;
  final bool isActive;

  factory ProductVariant.fromJson(Map<String, dynamic> json) {
    return ProductVariant(
      id: parseInt(json['id']),
      name: (json['name'] ?? '').toString(),
      priceAdjustment: parseDouble(json['price_adjustment']),
      stockQuantity: parseInt(json['stock_quantity']),
      isActive: parseBool(json['is_active'], true),
    );
  }
}

class ProductItem {
  const ProductItem({
    required this.id,
    required this.name,
    required this.slug,
    required this.sku,
    this.clientSku,
    this.brandName,
    this.countryOfOrigin = 'India',
    this.shortDescription,
    this.description,
    required this.regularPrice,
    this.salePrice,
    required this.websiteSalePrice,
    required this.websiteRegularPrice,
    this.prepaidDiscountAmount,
    this.effectivePrepaidDiscountAmount = 0.0,
    this.stockQuantity = 0,
    this.weightGrams = 0.0,
    this.packageWeightGrams,
    this.returnDays = 7,
    this.isCustomizable = false,
    this.status = 'active',
    this.ratingAvg = 0.0,
    this.ratingCount = 0,
    this.viewsCount = 0,
    this.likesCount = 0,
    this.images = const [],
    this.variants = const [],
    this.highlights = const [],
    this.reviews = const [],
    this.category,
    this.shop,
  });

  final int id;
  final String name;
  final String slug;
  final String sku;
  final String? clientSku;
  final String? brandName;
  final String countryOfOrigin;
  final String? shortDescription;
  final String? description;
  final double regularPrice;
  final double? salePrice;
  final double websiteSalePrice;
  final double websiteRegularPrice;
  final double? prepaidDiscountAmount;
  final double effectivePrepaidDiscountAmount;
  final int stockQuantity;
  final double weightGrams;
  final double? packageWeightGrams;
  final int returnDays;
  final bool isCustomizable;
  final String status;
  final double ratingAvg;
  final int ratingCount;
  final int viewsCount;
  final int likesCount;
  final List<String> images;
  final List<ProductVariant> variants;
  final List<String> highlights;
  final List<ReviewItem> reviews;
  final CategoryItem? category;
  final ShopItem? shop;

  String get primaryImageUrl =>
      images.isNotEmpty ? AppConfig.resolveMediaUrl(images.first) : '';

  double get displayPrice =>
      websiteSalePrice > 0 ? websiteSalePrice : (salePrice ?? regularPrice);

  double get displayMrp => websiteRegularPrice > 0 ? websiteRegularPrice : regularPrice;

  double resolvedOnlineDiscountForPrice(double unitPrice) {
    final fixed = effectivePrepaidDiscountAmount > 0
        ? effectivePrepaidDiscountAmount
        : (prepaidDiscountAmount ?? 0.0);
    if (fixed <= 0 || unitPrice <= 1.0) return 0.0;
    final cap = unitPrice - 1.0;
    return fixed > cap ? cap : fixed;
  }

  double get resolvedOnlineDiscount => resolvedOnlineDiscountForPrice(displayPrice);

  double get onlineNetPrice {
    final disc = resolvedOnlineDiscount;
    return disc > 0 ? (displayPrice - disc).clamp(1.0, displayPrice) : displayPrice;
  }

  factory ProductItem.fromJson(Map<String, dynamic> json) {
    final rawImages = (json['images'] as List<dynamic>?) ?? const [];
    final imagePaths = rawImages
        .map((img) {
          if (img is Map<String, dynamic>) {
            return (img['image_path'] ?? '').toString();
          }
          return img.toString();
        })
        .where((s) => s.isNotEmpty)
        .toList();

    final rawVariants = (json['variants'] as List<dynamic>?) ?? const [];
    final rawHighlights = (json['highlights'] as List<dynamic>?) ?? const [];
    final rawReviews = (json['reviews'] as List<dynamic>?) ?? const [];

    return ProductItem(
      id: parseInt(json['id']),
      name: (json['name'] ?? '').toString(),
      slug: (json['slug'] ?? '').toString(),
      sku: (json['sku'] ?? '').toString(),
      clientSku: json['client_sku']?.toString(),
      brandName: json['brand_name']?.toString(),
      countryOfOrigin: (json['country_of_origin'] ?? 'India').toString(),
      shortDescription: json['short_description']?.toString(),
      description: json['description']?.toString(),
      regularPrice: parseDouble(json['regular_price']),
      salePrice: json['sale_price'] != null ? parseDouble(json['sale_price']) : null,
      websiteSalePrice: parseDouble(json['website_sale_price']),
      websiteRegularPrice: parseDouble(json['website_regular_price']),
      prepaidDiscountAmount: json['prepaid_discount_amount'] != null
          ? parseDouble(json['prepaid_discount_amount'])
          : null,
      effectivePrepaidDiscountAmount: parseDouble(json['effective_prepaid_discount_amount'], 0.0),
      stockQuantity: parseInt(json['stock_quantity']),
      weightGrams: parseDouble(json['weight_grams']),
      packageWeightGrams: json['package_weight_grams'] != null
          ? parseDouble(json['package_weight_grams'])
          : null,
      returnDays: parseInt(json['return_days'], 7),
      isCustomizable: parseBool(json['is_customizable']),
      status: (json['status'] ?? 'active').toString(),
      ratingAvg: parseDouble(json['rating_avg']),
      ratingCount: parseInt(json['rating_count']),
      viewsCount: parseInt(json['views_count']),
      likesCount: parseInt(json['likes_count']),
      images: imagePaths,
      variants: rawVariants
          .whereType<Map<String, dynamic>>()
          .map(ProductVariant.fromJson)
          .toList(),
      highlights: rawHighlights.map((e) => e.toString()).toList(),
      reviews: rawReviews
          .whereType<Map<String, dynamic>>()
          .map(ReviewItem.fromJson)
          .toList(),
      category: json['category'] is Map<String, dynamic>
          ? CategoryItem.fromJson(json['category'] as Map<String, dynamic>)
          : null,
      shop: json['shop'] is Map<String, dynamic>
          ? ShopItem.fromJson(json['shop'] as Map<String, dynamic>)
          : null,
    );
  }
}

class MarketplaceEventItem {
  const MarketplaceEventItem({
    required this.id,
    required this.title,
    required this.slug,
    this.badgeLabel,
    this.discountPercent = 0.0,
    this.bannerImage,
    this.productsCount = 0,
  });

  final int id;
  final String title;
  final String slug;
  final String? badgeLabel;
  final double discountPercent;
  final String? bannerImage;
  final int productsCount;

  factory MarketplaceEventItem.fromJson(Map<String, dynamic> json) {
    return MarketplaceEventItem(
      id: parseInt(json['id']),
      title: (json['title'] ?? '').toString(),
      slug: (json['slug'] ?? '').toString(),
      badgeLabel: json['badge_label']?.toString(),
      discountPercent: parseDouble(json['discount_percent']),
      bannerImage: (json['poster_image'] ?? json['banner_image'])?.toString(),
      productsCount: parseInt(json['products_count']),
    );
  }
}

class CmsBlockItem {
  const CmsBlockItem({
    required this.id,
    required this.slug,
    required this.blockType,
    required this.title,
    this.subtitle,
    this.content = '',
    this.ctaLabel,
    this.ctaUrl,
  });

  final int id;
  final String slug;
  final String blockType;
  final String title;
  final String? subtitle;
  final String content;
  final String? ctaLabel;
  final String? ctaUrl;

  factory CmsBlockItem.fromJson(Map<String, dynamic> json) {
    return CmsBlockItem(
      id: parseInt(json['id']),
      slug: (json['slug'] ?? '').toString(),
      blockType: (json['block_type'] ?? 'page').toString(),
      title: (json['title'] ?? '').toString(),
      subtitle: json['subtitle']?.toString(),
      content: (json['content'] ?? '').toString(),
      ctaLabel: json['cta_label']?.toString(),
      ctaUrl: json['cta_url']?.toString(),
    );
  }
}

class ReviewItem {
  const ReviewItem({
    required this.id,
    required this.userName,
    this.productId,
    this.productName,
    this.shopId,
    this.rating = 5,
    this.title,
    this.comment,
    this.isVerifiedPurchase = false,
    this.isApproved = true,
    this.vendorReply,
    this.createdAt,
  });

  final int id;
  final String userName;
  final int? productId;
  final String? productName;
  final int? shopId;
  final int rating;
  final String? title;
  final String? comment;
  final bool isVerifiedPurchase;
  final bool isApproved;
  final String? vendorReply;
  final String? createdAt;

  factory ReviewItem.fromJson(Map<String, dynamic> json) {
    final userMap = json['user'] as Map<String, dynamic>?;
    final productMap = json['product'] as Map<String, dynamic>?;
    return ReviewItem(
      id: parseInt(json['id']),
      userName: (userMap?['name'] ?? json['user_name'] ?? 'Patron').toString(),
      productId: json['product_id'] != null ? parseInt(json['product_id']) : null,
      productName: productMap?['name']?.toString(),
      shopId: json['shop_id'] != null ? parseInt(json['shop_id']) : null,
      rating: parseInt(json['rating'], 5),
      title: json['title']?.toString(),
      comment: json['comment']?.toString(),
      isVerifiedPurchase: parseBool(json['is_verified_purchase']),
      isApproved: parseBool(json['is_approved'], true),
      vendorReply: json['vendor_reply']?.toString(),
      createdAt: json['created_at']?.toString(),
    );
  }
}

class EngagementPoint {
  const EngagementPoint({
    required this.date,
    required this.label,
    this.views = 0,
    this.likes = 0,
    this.reviews = 0,
  });

  final String date;
  final String label;
  final int views;
  final int likes;
  final int reviews;

  factory EngagementPoint.fromJson(Map<String, dynamic> json) {
    return EngagementPoint(
      date: (json['date'] ?? '').toString(),
      label: (json['label'] ?? '').toString(),
      views: parseInt(json['views']),
      likes: parseInt(json['likes']),
      reviews: parseInt(json['reviews']),
    );
  }
}
