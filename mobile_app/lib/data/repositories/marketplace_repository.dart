import '../../domain/models/commerce_models.dart';
import '../../domain/models/marketplace_models.dart';
import '../services/api_client.dart';

class HomeMarketplaceBundle {
  const HomeMarketplaceBundle({
    required this.platform,
    required this.categories,
    this.allCategories = const [],
    required this.featuredShops,
    required this.featuredProducts,
    this.bestSellers = const [],
    this.categorySections = const [],
    required this.events,
  });

  final PlatformConfig platform;
  final List<CategoryItem> categories;
  final List<CategoryItem> allCategories;
  final List<ShopItem> featuredShops;
  final List<ProductItem> featuredProducts;
  final List<ProductItem> bestSellers;
  final List<CategoryProductSection> categorySections;
  final List<MarketplaceEventItem> events;
}

class ProductDetailBundle {
  const ProductDetailBundle({
    required this.product,
    this.relatedProducts = const [],
  });

  final ProductItem product;
  final List<ProductItem> relatedProducts;
}

class MarketplaceRepository {
  MarketplaceRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<HomeMarketplaceBundle> fetchHome() async {
    final json = await _api.get('/marketplace/home');
    return HomeMarketplaceBundle(
      platform: PlatformConfig.fromJson(json['platform'] as Map<String, dynamic>?),
      categories: ((json['categories'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(CategoryItem.fromJson)
          .toList(),
      allCategories: ((json['all_categories'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(CategoryItem.fromJson)
          .toList(),
      featuredShops: ((json['featured_shops'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ShopItem.fromJson)
          .toList(),
      featuredProducts: ((json['featured_products'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ProductItem.fromJson)
          .toList(),
      bestSellers: ((json['best_sellers'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ProductItem.fromJson)
          .toList(),
      categorySections: ((json['category_sections'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(CategoryProductSection.fromJson)
          .toList(),
      events: ((json['events'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(MarketplaceEventItem.fromJson)
          .toList(),
    );
  }

  Future<List<CategoryItem>> fetchCategories() async {
    final json = await _api.get('/marketplace/categories');
    final raw = (json['tree'] as List<dynamic>?) ?? (json['categories'] as List<dynamic>?) ?? const [];
    return raw.whereType<Map<String, dynamic>>().map(CategoryItem.fromJson).toList();
  }

  Future<List<ProductItem>> fetchProducts({
    String? query,
    String? categorySlug,
    String? shopSlug,
    String? eventSlug,
    double? minPrice,
    double? maxPrice,
    String sort = 'latest',
  }) async {
    final q = <String, String>{'sort': sort, 'per_page': '24'};
    if (query != null && query.trim().isNotEmpty) q['q'] = query.trim();
    if (categorySlug != null && categorySlug.isNotEmpty) q['category'] = categorySlug;
    if (shopSlug != null && shopSlug.isNotEmpty) q['shop'] = shopSlug;
    if (eventSlug != null && eventSlug.isNotEmpty) q['event'] = eventSlug;
    if (minPrice != null && minPrice > 0) q['min_price'] = minPrice.toStringAsFixed(0);
    if (maxPrice != null && maxPrice > 0) q['max_price'] = maxPrice.toStringAsFixed(0);

    final json = await _api.get('/marketplace/products', query: q);
    return ((json['data'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(ProductItem.fromJson)
        .toList();
  }

  Future<ProductDetailBundle> fetchProductDetailBundle(String slug) async {
    final json = await _api.get('/marketplace/products/$slug');
    return ProductDetailBundle(
      product: ProductItem.fromJson(json['product'] as Map<String, dynamic>),
      relatedProducts: ((json['related_products'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(ProductItem.fromJson)
          .toList(),
    );
  }

  Future<ProductItem> fetchProductDetail(String slug) async {
    final bundle = await fetchProductDetailBundle(slug);
    return bundle.product;
  }

  Future<int?> recordProductView(int productId) async {
    try {
      final json = await _api.post('/marketplace/products/$productId/view');
      final raw = json['views_count'];
      return raw is num ? raw.toInt() : int.tryParse(raw?.toString() ?? '');
    } catch (_) {
      return null;
    }
  }

  Future<int?> recordShopView(int shopId) async {
    try {
      final json = await _api.post('/marketplace/shops/$shopId/view');
      final raw = json['views_count'];
      return raw is num ? raw.toInt() : int.tryParse(raw?.toString() ?? '');
    } catch (_) {
      return null;
    }
  }

  Future<List<ShopItem>> fetchShops({String? query}) async {
    final json = await _api.get(
      '/marketplace/shops',
      query: query != null && query.trim().isNotEmpty ? {'q': query.trim()} : null,
    );
    return ((json['data'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(ShopItem.fromJson)
        .toList();
  }

  Future<({CmsBlockItem page, List<CmsBlockItem> faqs})> fetchCmsPage(String slug) async {
    final json = await _api.get('/cms/pages/$slug');
    return (
      page: CmsBlockItem.fromJson(json['page'] as Map<String, dynamic>),
      faqs: ((json['faqs'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(CmsBlockItem.fromJson)
          .toList(),
    );
  }

  Future<({PlatformConfig platform, List<CmsBlockItem> faqs})> fetchHelpDeskInfo() async {
    final json = await _api.get('/help-desk');
    return (
      platform: PlatformConfig.fromJson(json['platform'] as Map<String, dynamic>?),
      faqs: ((json['faqs'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(CmsBlockItem.fromJson)
          .toList(),
    );
  }

  Future<String> submitHelpDeskTicket({
    String? guestName,
    String? guestEmail,
    String? guestPhone,
    required String category,
    required String priority,
    required String subject,
    required String message,
  }) async {
    final json = await _api.post('/help-desk/tickets', body: {
      if (guestName != null) 'guest_name': guestName.trim(),
      if (guestEmail != null) 'guest_email': guestEmail.trim(),
      if (guestPhone != null && guestPhone.trim().isNotEmpty) 'guest_phone': guestPhone.trim(),
      'category': category,
      'priority': priority,
      'subject': subject.trim(),
      'message': message.trim(),
    });
    final ticket = json['ticket'] as Map<String, dynamic>?;
    return (ticket?['ticket_number'] ?? 'Submitted').toString();
  }

  Future<CustomerOrder> trackOrder({
    required String orderNumber,
    required String verify,
  }) async {
    final json = await _api.post('/marketplace/track-order', body: {
      'order_number': orderNumber.trim(),
      'verify': verify.trim(),
    });
    return CustomerOrder.fromJson(json['order'] as Map<String, dynamic>);
  }
}
