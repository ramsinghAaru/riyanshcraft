import 'dart:io';

import '../../domain/models/commerce_models.dart';
import '../../domain/models/marketplace_models.dart';
import '../../domain/models/vendor_models.dart';
import '../services/api_client.dart';

class VendorRepository {
  VendorRepository({required ApiClient apiClient}) : _api = apiClient;

  final ApiClient _api;

  Future<({VendorDashboardStats stats, List<VendorOrderSummary> recentOrders})> fetchOverview() async {
    final json = await _api.get('/vendor/dashboard');
    final stats = VendorDashboardStats.fromJson(
      (json['stats'] as Map<String, dynamic>?) ?? const <String, dynamic>{},
    );
    final recent = ((json['recent_orders'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(VendorOrderSummary.fromJson)
        .toList();
    return (stats: stats, recentOrders: recent);
  }

  Future<List<CategoryItem>> fetchCategories() async {
    final json = await _api.get('/vendor/categories');
    return ((json['categories'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(CategoryItem.fromJson)
        .toList();
  }

  Future<List<ProductItem>> fetchProducts() async {
    final json = await _api.get('/vendor/products');
    return ((json['data'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(ProductItem.fromJson)
        .toList();
  }

  Future<List<String>> stageProductImages(List<String> filePaths) async {
    if (filePaths.isEmpty) return const [];
    final files = filePaths.map(File.new).where((f) => f.existsSync()).toList();
    if (files.isEmpty) return const [];
    final stagedUrls = <String>[];
    for (final file in files) {
      final json = await _api.postMultipart(
        '/vendor/products/stage-image',
        fields: const <String, String>{},
        files: {'image': file},
      );
      final singleUrl = ((json['image'] as Map<String, dynamic>?)?['url'] ?? '').toString().trim();
      if (singleUrl.isNotEmpty) {
        stagedUrls.add(singleUrl);
      } else {
        for (final entry in ((json['images'] as List<dynamic>?) ?? const []).whereType<Map<String, dynamic>>()) {
          final u = (entry['url'] ?? '').toString().trim();
          if (u.isNotEmpty) stagedUrls.add(u);
        }
      }
    }
    return stagedUrls;
  }

  Future<ProductItem> createProduct({
    required int categoryId,
    required String sku,
    required String name,
    required double regularPrice,
    double? salePrice,
    required int stockQuantity,
    required double weightGrams,
    required String shortDescription,
    List<String> imageUrls = const [],
  }) async {
    final cleanedUrls = imageUrls.map((u) => u.trim()).where((u) => u.isNotEmpty).toList();
    final json = await _api.post('/vendor/products', body: {
      'category_id': categoryId,
      if (sku.trim().isNotEmpty) 'client_sku': sku.trim(),
      if (sku.trim().isNotEmpty) 'sku': sku.trim(),
      'name': name.trim(),
      'regular_price': regularPrice,
      if (salePrice != null && salePrice > 0) 'sale_price': salePrice,
      'stock_quantity': stockQuantity,
      'weight_grams': weightGrams,
      'package_weight_grams': weightGrams,
      'short_description': shortDescription.trim(),
      'country_of_origin': 'India',
      if (cleanedUrls.isNotEmpty) 'image_urls': cleanedUrls,
    });
    return ProductItem.fromJson(json['product'] as Map<String, dynamic>);
  }

  Future<List<VendorOrderSummary>> fetchOrders() async {
    final json = await _api.get('/vendor/orders');
    return ((json['data'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(VendorOrderSummary.fromJson)
        .toList();
  }

  Future<void> updateOrderStatus({
    required int vendorOrderId,
    required String status,
  }) async {
    await _api.patch('/vendor/orders/$vendorOrderId/status', body: {'status': status});
  }
}
