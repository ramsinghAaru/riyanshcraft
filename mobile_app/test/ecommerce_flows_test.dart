import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:riyansh_living_app/data/services/api_client.dart';
import 'package:riyansh_living_app/data/services/token_storage_service.dart';
import 'package:riyansh_living_app/domain/models/app_user.dart';
import 'package:riyansh_living_app/ui/core/app_state.dart';
import 'package:riyansh_living_app/ui/core/theme.dart';
import 'package:riyansh_living_app/ui/core/widgets/product_card.dart';
import 'package:riyansh_living_app/ui/core/widgets/theme_png_icon.dart';
import 'package:riyansh_living_app/ui/features/account/views/account_screen.dart';
import 'package:riyansh_living_app/ui/features/account/views/wishlist_screen.dart';
import 'package:riyansh_living_app/ui/features/cart/views/cart_checkout_screen.dart';
import 'package:riyansh_living_app/ui/features/catalog/views/product_detail_screen.dart';
import 'package:riyansh_living_app/ui/features/home/views/home_screen.dart';
import 'package:riyansh_living_app/ui/features/vendor/views/vendor_studio_screen.dart';
import 'package:shared_preferences/shared_preferences.dart';

class _InMemoryTokenStorage extends TokenStorageService {
  String? _token = 'test_sanctum_token';

  @override
  Future<String?> readToken() async => _token;

  @override
  Future<void> saveToken(String token) async => _token = token;

  @override
  Future<void> clearToken() async => _token = null;
}

class _FakeBackendState {
  int cartQty = 0;
  bool wishlisted = false;
  bool orderPlaced = false;
  int reorderCalls = 0;
  String vendorOrderStatus = 'pending';
  int passwordChanges = 0;
  bool accountDeleted = false;
}

AppState _createTestAppState(_FakeBackendState state, AppUser user) {
  final storage = _InMemoryTokenStorage();
  final mockHttp = MockClient((req) async {
    final path = req.url.path;

    if (path.endsWith('/marketplace/home')) {
      return http.Response(
        jsonEncode({
          'platform': {
            'marketplace_name': 'RIYANSH LIVING',
            'include_shipping_in_website_price': true,
            'max_vendor_product_weight_kg': 6,
            'online_payment_discount_percent': 5,
          },
          'categories': [
            {'id': 1, 'name': 'Wooden Crafts', 'slug': 'wooden-crafts'},
            {'id': 2, 'name': 'Macramé Decor', 'slug': 'macrame-decor'},
          ],
          'all_categories': [
            {'id': 1, 'name': 'Wooden Crafts', 'slug': 'wooden-crafts'},
            {'id': 2, 'name': 'Macramé Decor', 'slug': 'macrame-decor'},
          ],
          'featured_shops': [
            {'id': 1, 'name': 'Jodhpur Woodcraft Atelier', 'slug': 'jodhpur-woodcraft', 'city': 'Jodhpur', 'state': 'Rajasthan'},
          ],
          'best_sellers': [
            {
              'id': 10,
              'name': 'Solid Sheesham Desk Stand',
              'slug': 'sheesham-desk-stand',
              'sku': 'RL-SH-10',
              'regular_price': 1599,
              'sale_price': 1199,
              'website_sale_price': 1199,
              'website_regular_price': 1599,
              'stock_quantity': 8,
              'weight_grams': 850,
              'status': 'active',
              'shop': {'id': 1, 'name': 'Jodhpur Woodcraft Atelier', 'slug': 'jodhpur-woodcraft'},
            },
          ],
          'category_sections': [
            {
              'category': {'id': 1, 'name': 'Wooden Crafts', 'slug': 'wooden-crafts'},
              'products': [
                {
                  'id': 10,
                  'name': 'Solid Sheesham Desk Stand',
                  'slug': 'sheesham-desk-stand',
                  'sku': 'RL-SH-10',
                  'regular_price': 1599,
                  'sale_price': 1199,
                  'website_sale_price': 1199,
                  'website_regular_price': 1599,
                  'stock_quantity': 8,
                  'weight_grams': 850,
                  'status': 'active',
                  'shop': {'id': 1, 'name': 'Jodhpur Woodcraft Atelier', 'slug': 'jodhpur-woodcraft'},
                },
              ],
            },
          ],
          'featured_products': [
            {
              'id': 10,
              'name': 'Solid Sheesham Desk Stand',
              'slug': 'sheesham-desk-stand',
              'sku': 'RL-SH-10',
              'regular_price': 1599,
              'sale_price': 1199,
              'website_sale_price': 1199,
              'website_regular_price': 1599,
              'stock_quantity': 8,
              'weight_grams': 850,
              'status': 'active',
              'shop': {'id': 1, 'name': 'Jodhpur Woodcraft Atelier', 'slug': 'jodhpur-woodcraft'},
            },
          ],
          'events': [],
        }),
        200,
      );
    }

    if (path.endsWith('/marketplace/products/sheesham-desk-stand')) {
      return http.Response(
        jsonEncode({
          'product': {
            'id': 10,
            'name': 'Solid Sheesham Desk Stand',
            'slug': 'sheesham-desk-stand',
            'sku': 'RL-SH-10',
            'regular_price': 1599,
            'sale_price': 1199,
            'website_sale_price': 1199,
            'website_regular_price': 1599,
            'stock_quantity': 8,
            'weight_grams': 850,
            'return_days': 7,
            'country_of_origin': 'India',
            'short_description': 'Handcrafted from seasoned Sheesham timber.',
            'status': 'active',
            'category': {'id': 1, 'name': 'Wooden Crafts', 'slug': 'wooden-crafts'},
            'shop': {'id': 1, 'name': 'Jodhpur Woodcraft Atelier', 'slug': 'jodhpur-woodcraft'},
            'variants': [
              {'id': 101, 'name': 'Natural Wax', 'price_adjustment': 0, 'stock_quantity': 5},
              {'id': 102, 'name': 'Smoked Walnut', 'price_adjustment': 100, 'stock_quantity': 3},
            ],
            'images': [],
          },
          'related_products': [
            {
              'id': 11,
              'name': 'Solid Sheesham Pen Stand',
              'slug': 'sheesham-pen-stand',
              'sku': 'RL-SH-11',
              'regular_price': 999,
              'sale_price': 649,
              'website_sale_price': 649,
              'website_regular_price': 999,
              'stock_quantity': 12,
              'weight_grams': 420,
              'status': 'active',
              'shop': {'id': 1, 'name': 'Jodhpur Woodcraft Atelier', 'slug': 'jodhpur-woodcraft'},
            },
          ],
        }),
        200,
      );
    }

    if (path.endsWith('/customer/cart') && req.method == 'POST') {
      final decoded = jsonDecode(req.body) as Map<String, dynamic>;
      state.cartQty += (decoded['quantity'] as num?)?.toInt() ?? 1;
      return http.Response(jsonEncode(_cartJson(state.cartQty)), 200);
    }

    if (path.endsWith('/customer/cart') && req.method == 'GET') {
      return http.Response(jsonEncode(_cartJson(state.cartQty)), 200);
    }

    if (path.endsWith('/customer/addresses')) {
      return http.Response(
        jsonEncode({
          'addresses': [
            {
              'id': 5,
              'label': 'Home',
              'recipient_name': 'Meera Kapoor',
              'phone': '9893012345',
              'address_line_1': '142 Indiranagar',
              'city': 'Bengaluru',
              'state': 'Karnataka',
              'pincode': '560038',
              'is_default': true,
            },
          ],
        }),
        200,
      );
    }

    if (path.endsWith('/customer/wallet')) {
      return http.Response(jsonEncode({'wallet_balance': 0, 'referral_bonus_amount': 100, 'transactions': []}), 200);
    }

    if (path.endsWith('/customer/wishlist') && req.method == 'GET') {
      return http.Response(
        jsonEncode({
          'wishlist': state.wishlisted
              ? [
                  {
                    'id': 501,
                    'product_id': 10,
                    'product': {
                      'id': 10,
                      'name': 'Solid Sheesham Desk Stand',
                      'slug': 'sheesham-desk-stand',
                      'sku': 'RL-SH-10',
                      'regular_price': 1599,
                      'sale_price': 1199,
                      'website_sale_price': 1199,
                      'website_regular_price': 1599,
                      'stock_quantity': 8,
                      'weight_grams': 850,
                      'status': 'active',
                      'shop': {'id': 1, 'name': 'Jodhpur Woodcraft Atelier', 'slug': 'jodhpur-woodcraft'},
                    },
                  },
                ]
              : [],
        }),
        200,
      );
    }

    if (path.endsWith('/customer/wishlist/toggle') && req.method == 'POST') {
      state.wishlisted = !state.wishlisted;
      return http.Response(
        jsonEncode({
          'wishlisted': state.wishlisted,
          'message': state.wishlisted ? 'Saved to wishlist.' : 'Removed from wishlist.',
        }),
        200,
      );
    }

    if (path.endsWith('/customer/checkout') && req.method == 'POST') {
      state.orderPlaced = true;
      state.cartQty = 0;
      return http.Response(
        jsonEncode({
          'order': {
            'id': 901,
            'order_number': 'RL-ORD-2026-901',
            'order_status': 'confirmed',
            'payment_status': 'paid',
            'payment_method': 'cashfree',
            'grand_total': 1139.05,
            'invoices': [
              {
                'id': 501,
                'invoice_number': 'INV-ORD-202612-00901',
                'issuer_name': 'RIYANSH LIVING - Riyansh Craft Studio',
                'billing_name': 'Aarav Mehta',
                'subtotal': 1199,
                'discount_amount': 59.95,
                'tax_amount': 54.24,
                'total_amount': 1139.05,
                'line_items': [
                  {
                    'description': 'Solid Sheesham Desk Stand (Natural Wax)',
                    'hsn_code': '4420',
                    'quantity': 1,
                    'taxable_value': 1084.81,
                    'gst_percent': 5,
                    'gst_amount': 54.24,
                    'total': 1139.05,
                  },
                ],
              },
            ],
          },
        }),
        201,
      );
    }

    if (path.endsWith('/customer/orders') && req.method == 'GET') {
      return http.Response(
        jsonEncode({
          'data': [
            {
              'id': 901,
              'order_number': 'RL-ORD-2026-901',
              'order_status': 'shipped',
              'payment_status': 'paid',
              'payment_method': 'cashfree',
              'grand_total': 1139.05,
              'shipping_total': 0,
              'invoices': [
                {
                  'id': 501,
                  'invoice_number': 'INV-ORD-202612-00901',
                  'issuer_name': 'RIYANSH LIVING - Riyansh Craft Studio',
                  'billing_name': 'Aarav Mehta',
                  'subtotal': 1199,
                  'discount_amount': 59.95,
                  'tax_amount': 54.24,
                  'total_amount': 1139.05,
                  'line_items': [
                    {
                      'description': 'Solid Sheesham Desk Stand (Natural Wax)',
                      'hsn_code': '4420',
                      'quantity': 1,
                      'taxable_value': 1084.81,
                      'gst_percent': 5,
                      'gst_amount': 54.24,
                      'total': 1139.05,
                    },
                  ],
                },
              ],
              'vendor_orders': [
                {
                  'id': 77,
                  'sub_order_number': 'RL-SUB-77',
                  'status': 'shipped',
                  'shop': {'name': 'Jodhpur Woodcraft Atelier'},
                  'shipment': {
                    'courier_name': 'Shiprocket',
                    'tracking_number': 'SR-AWB-901',
                    'status': 'in_transit',
                  },
                  'items': [
                    {
                      'id': 1,
                      'product_id': 10,
                      'product_name': 'Solid Sheesham Desk Stand',
                      'variant_name': 'Natural Wax',
                      'quantity': 1,
                      'unit_price': 1199,
                      'line_total': 1199,
                      'product': {'id': 10, 'slug': 'sheesham-desk-stand'},
                    },
                  ],
                },
              ],
            },
          ],
        }),
        200,
      );
    }

    if (path.endsWith('/customer/orders/901/reorder') && req.method == 'POST') {
      state.reorderCalls++;
      state.cartQty = 1;
      return http.Response(
        jsonEncode({
          'message': '1 item(s) added to bag from order RL-ORD-2026-901!',
          'added_count': 1,
          'skipped_items': [],
          ..._cartJson(1),
        }),
        200,
      );
    }

    if (path.endsWith('/vendor/dashboard')) {
      return http.Response(
        jsonEncode({
          'stats': {
            'product_count': 1,
            'pending_orders_count': state.vendorOrderStatus == 'pending' ? 1 : 0,
            'total_sales': 1100,
            'return_deductions': 0,
            'total_views': 24,
            'total_likes': 5,
            'total_reviews': 1,
            'avg_rating': 5.0,
          },
          'engagement_series': [
            {'date': '2026-12-06', 'label': '06 Dec', 'views': 10, 'likes': 2, 'reviews': 0},
            {'date': '2026-12-07', 'label': '07 Dec', 'views': 14, 'likes': 3, 'reviews': 1},
          ],
          'recent_orders': [_vendorOrderJson(state.vendorOrderStatus)],
        }),
        200,
      );
    }

    if (path.endsWith('/vendor/analytics')) {
      return http.Response(
        jsonEncode({
          'summary': {
            'total_views': 24,
            'product_views': 18,
            'shop_views': 6,
            'total_likes': 5,
            'total_reviews': 1,
            'avg_rating': 5.0,
          },
          'daily_series': [
            {'date': '2026-12-06', 'label': '06 Dec', 'views': 10, 'likes': 2, 'reviews': 0},
            {'date': '2026-12-07', 'label': '07 Dec', 'views': 14, 'likes': 3, 'reviews': 1},
          ],
          'top_products': [
            {
              'id': 10,
              'name': 'Solid Sheesham Desk Stand',
              'slug': 'sheesham-desk-stand',
              'sku': 'RL-SH-10',
              'regular_price': 1599,
              'sale_price': 1199,
              'website_sale_price': 1199,
              'website_regular_price': 1599,
              'views_count': 18,
              'likes_count': 5,
              'rating_avg': 5.0,
              'rating_count': 1,
            },
          ],
          'reviews': [
            {
              'id': 91,
              'rating': 5,
              'title': 'Heirloom Wood Finish',
              'comment': 'Looks sturdy on my desk!',
              'product_id': 10,
              'product': {'id': 10, 'name': 'Solid Sheesham Desk Stand'},
              'user': {'id': 1, 'name': 'Meera Kapoor'},
            },
          ],
        }),
        200,
      );
    }

    if (path.contains('/marketplace/products/') && path.endsWith('/view') && req.method == 'POST') {
      return http.Response(jsonEncode({'views_count': 19}), 200);
    }

    if (path.endsWith('/vendor/categories')) {
      return http.Response(
        jsonEncode({
          'categories': [
            {'id': 1, 'name': 'Wooden Crafts', 'slug': 'wooden-crafts'},
          ],
        }),
        200,
      );
    }

    if (path.endsWith('/vendor/products') && req.method == 'GET') {
      return http.Response(
        jsonEncode({
          'data': [
            {
              'id': 10,
              'name': 'Solid Sheesham Desk Stand',
              'slug': 'sheesham-desk-stand',
              'sku': 'RL-SH-10',
              'regular_price': 1599,
              'sale_price': 1199,
              'website_sale_price': 1199,
              'website_regular_price': 1599,
              'stock_quantity': 8,
              'weight_grams': 850,
              'status': 'active',
            },
          ],
        }),
        200,
      );
    }

    if (path.endsWith('/auth/change-password') && req.method == 'POST') {
      state.passwordChanges++;
      return http.Response(jsonEncode({'message': 'Password updated cleanly.'}), 200);
    }

    if (path.endsWith('/auth/delete-account') && req.method == 'POST') {
      state.accountDeleted = true;
      return http.Response(jsonEncode({'message': 'Account and profile deleted cleanly.'}), 200);
    }

    if (path.endsWith('/vendor/orders') && req.method == 'GET') {
      return http.Response(
        jsonEncode({'data': [_vendorOrderJson(state.vendorOrderStatus)]}),
        200,
      );
    }

    if (path.endsWith('/vendor/orders/77/status') && req.method == 'PATCH') {
      final decoded = jsonDecode(req.body) as Map<String, dynamic>;
      state.vendorOrderStatus = (decoded['status'] ?? 'confirmed').toString();
      return http.Response(jsonEncode({'message': 'Updated'}), 200);
    }

    return http.Response(jsonEncode({'message': 'Not mocked: $path'}), 404);
  });

  final apiClient = ApiClient(tokenStorage: storage, httpClient: mockHttp);
  return AppState(tokenStorage: storage, apiClient: apiClient)..setUser(user);
}

Map<String, dynamic> _cartJson(int qty) {
  if (qty <= 0) {
    return {'items': [], 'item_count': 0, 'subtotal': 0};
  }
  return {
    'items': [
      {
        'id': 1,
        'product_id': 10,
        'quantity': qty,
        'unit_price': 1199,
        'line_total': 1199 * qty,
        'product': {
          'id': 10,
          'name': 'Solid Sheesham Desk Stand',
          'slug': 'sheesham-desk-stand',
          'sku': 'RL-SH-10',
          'regular_price': 1599,
          'sale_price': 1199,
          'website_sale_price': 1199,
          'website_regular_price': 1599,
          'stock_quantity': 8,
          'weight_grams': 850,
          'status': 'active',
          'shop': {'id': 1, 'name': 'Jodhpur Woodcraft Atelier', 'slug': 'jodhpur-woodcraft'},
        },
        'variant': {'id': 101, 'name': 'Natural Wax', 'price_adjustment': 0},
      },
    ],
    'item_count': qty,
    'subtotal': 1199 * qty,
  };
}

Map<String, dynamic> _vendorOrderJson(String status) {
  return {
    'id': 77,
    'sub_order_number': 'RL-SUB-77',
    'status': status,
    'vendor_net_amount': 1100,
    'return_payout_deduction': 0,
    'items': [
      {
        'id': 1,
        'product_id': 10,
        'product_name': 'Solid Sheesham Desk Stand',
        'variant_name': 'Natural Wax',
        'quantity': 1,
        'unit_price': 1199,
        'line_total': 1199,
      },
    ],
  };
}

Widget _wrapWithRouter(AppState appState, {required String initialLocation}) {
  final router = GoRouter(
    initialLocation: initialLocation,
    routes: [
      GoRoute(path: '/', builder: (_, __) => const HomeScreen()),
      GoRoute(path: '/products/:slug', builder: (_, s) => ProductDetailScreen(slug: s.pathParameters['slug']!)),
      GoRoute(path: '/cart', builder: (_, __) => const CartCheckoutScreen()),
      GoRoute(path: '/account', builder: (_, __) => const AccountScreen()),
      GoRoute(path: '/wishlist', builder: (_, __) => const WishlistScreen()),
      GoRoute(path: '/track-order', builder: (_, __) => const Scaffold(body: Center(child: Text('Track Screen')))),
      GoRoute(path: '/vendor-studio', builder: (_, __) => const VendorStudioScreen()),
    ],
  );
  return AppScope(
    appState: appState,
    child: MaterialApp.router(
      theme: RiyanshTheme.buildLightTheme(),
      routerConfig: router,
    ),
  );
}

void main() {
  setUp(() {
    SharedPreferences.setMockInitialValues({'rl_sanctum_token': 'test_sanctum_token'});
  });

  testWidgets('Customer ecommerce flow: Home -> PDP Related Products -> Add to Bag -> Order Confirmation -> Account Buy Again Reorder', (tester) async {
    tester.view.physicalSize = const Size(430, 932);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    final state = _FakeBackendState();
    const customer = AppUser(
      id: 1,
      name: 'Meera Kapoor',
      email: 'customer@riyanshliving.in',
      phone: '9893012345',
      primaryRole: 'customer',
      roles: ['customer'],
    );
    final appState = _createTestAppState(state, customer);

    // 1. Home renders Website-aligned editorial hero, categories, collections & Wishlist toggle
    await tester.pumpWidget(_wrapWithRouter(appState, initialLocation: '/'));
    await tester.pumpAndSettle();
    expect(find.text('Handcrafted Warmth for Mindful Homes'), findsOneWidget);
    expect(find.text('Explore Collection'), findsOneWidget);
    expect(find.text('Explore Artisan Shops'), findsOneWidget);
    final homeScroll = find.byWidgetPredicate((w) => w is Scrollable && w.axisDirection == AxisDirection.down).first;
    await tester.scrollUntilVisible(find.text('Curated Craft Categories'), 250, scrollable: homeScroll);
    expect(find.text('Curated Craft Categories'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('BEST SELLERS • TOP 4 PICKS'), 250, scrollable: homeScroll);
    expect(find.text('BEST SELLERS • TOP 4 PICKS'), findsOneWidget);
    expect(find.text('Customer Favorites'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Connoisseur Collections'), 250, scrollable: homeScroll);
    expect(find.text('Connoisseur Collections'), findsOneWidget);

    // Toggle wishlist on ProductCard & verify WishlistScreen shows saved item
    await tester.scrollUntilVisible(find.byType(ProductCard).first, 250, scrollable: homeScroll);
    final cardHeart = find.descendant(
      of: find.byType(ProductCard).first,
      matching: find.byWidgetPredicate((w) => w is ThemePngIcon && w.name == 'wishlist'),
    );
    await tester.ensureVisible(cardHeart);
    await tester.pumpAndSettle();
    await tester.tap(cardHeart);
    await tester.pumpAndSettle();
    expect(state.wishlisted, isTrue);
    expect(appState.wishlistCount, 1);

    await tester.pumpWidget(_wrapWithRouter(appState, initialLocation: '/wishlist'));
    await tester.pumpAndSettle();
    expect(find.text('Curated Wishlist'), findsOneWidget);
    expect(find.text('Solid Sheesham Desk Stand'), findsOneWidget);

    // 2. Product Detail renders Craft Integrity, variant chip, Related Products & adds to bag
    await tester.pumpWidget(_wrapWithRouter(appState, initialLocation: '/products/sheesham-desk-stand'));
    await tester.pumpAndSettle();
    expect(find.text('Solid Sheesham Desk Stand'), findsAtLeastNWidgets(1));
    final verticalScroll = find.byWidgetPredicate((w) => w is Scrollable && w.axisDirection == AxisDirection.down).first;
    await tester.scrollUntilVisible(find.text('Craft Integrity'), 250, scrollable: verticalScroll);
    expect(find.text('Craft Integrity'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Complete the Sanctuary'), 300, scrollable: verticalScroll);
    expect(find.text('Complete the Sanctuary'), findsOneWidget);
    expect(find.text('Solid Sheesham Pen Stand'), findsOneWidget);

    await tester.tap(find.text('Add to Bag'));
    await tester.pumpAndSettle();
    expect(appState.cartCount, 1);

    // 3. Cart & Checkout renders product image/atelier/finish, places order & displays Order Confirmation
    await tester.pumpWidget(_wrapWithRouter(appState, initialLocation: '/cart'));
    await tester.pumpAndSettle();
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    expect(find.text('100% HANDCRAFTED GUARANTEE'), findsOneWidget);
    expect(find.text('ATELIER: JODHPUR WOODCRAFT ATELIER'), findsOneWidget);
    expect(find.text('Finish: Natural Wax'), findsOneWidget);
    expect(find.byType(Image), findsWidgets);
    final cartScroll = find.byWidgetPredicate((w) => w is Scrollable && w.axisDirection == AxisDirection.down).first;
    await tester.scrollUntilVisible(find.text('Place Order →'), 250, scrollable: cartScroll);
    await tester.ensureVisible(find.text('Place Order →'));
    ScaffoldMessenger.of(tester.element(find.text('Place Order →'))).clearSnackBars();
    await tester.pumpAndSettle();
    await tester.tap(find.text('Place Order →'));
    await tester.pumpAndSettle();
    expect(state.orderPlaced, isTrue);
    expect(find.text('Order Confirmed with Reverence'), findsOneWidget);
    expect(find.text('RL-ORD-2026-901'), findsOneWidget);
    expect(find.text('View GST Tax Invoice'), findsOneWidget);

    // 4. Account Orders History displays shipping AWB, Tax Invoice sheet & Reorder ("Buy Again") flow
    await tester.pumpWidget(_wrapWithRouter(appState, initialLocation: '/account'));
    await tester.pumpAndSettle();
    final accScroll = find.byWidgetPredicate((w) => w is Scrollable && w.axisDirection == AxisDirection.down).first;
    // Verify removed pages (Terms & Conditions / Shipping & Returns) are not shown on Customer Account
    expect(find.text('Terms & Conditions'), findsNothing);
    expect(find.text('Shipping & 7-Day Returns Policy'), findsNothing);

    await tester.scrollUntilVisible(find.text('Order History & Heirlooms'), 250, scrollable: accScroll);
    expect(find.text('Order History & Heirlooms'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Tax Invoice'), 250, scrollable: accScroll);
    await tester.drag(accScroll, const Offset(0, -160));
    await tester.pumpAndSettle();
    expect(find.text('RL-ORD-2026-901'), findsOneWidget);
    expect(find.textContaining('SR-AWB-901'), findsOneWidget);

    ScaffoldMessenger.of(tester.element(find.text('Tax Invoice'))).clearSnackBars();
    await tester.pumpAndSettle();
    await tester.tap(find.text('Tax Invoice'));
    await tester.pumpAndSettle();
    expect(find.text('TAX INVOICE'), findsOneWidget);
    expect(find.text('INV-ORD-202612-00901'), findsOneWidget);
    expect(find.textContaining('HSN 4420'), findsOneWidget);
    await tester.tap(find.text('Close'));
    await tester.pumpAndSettle();

    ScaffoldMessenger.of(tester.element(find.text('Buy Again'))).clearSnackBars();
    await tester.pumpAndSettle();
    await tester.tap(find.text('Buy Again'));
    await tester.pumpAndSettle();
    expect(state.reorderCalls, 1);
    expect(appState.cartCount, 1);

    // Return to Account screen after Buy Again navigated to /cart and verify Security options
    await tester.pumpWidget(_wrapWithRouter(appState, initialLocation: '/account'));
    await tester.pumpAndSettle();
    final accSecurityScroll = find.byWidgetPredicate((w) => w is Scrollable && w.axisDirection == AxisDirection.down).first;
    await tester.scrollUntilVisible(find.text('Change Password'), 250, scrollable: accSecurityScroll);
    expect(find.text('Change Password'), findsOneWidget);
    expect(find.text('Delete Account'), findsOneWidget);
  });

  testWidgets('Vendor ecommerce flow: Accept Order -> Mark Ready to Pick -> Craft Catalog & Security Controls', (tester) async {
    tester.view.physicalSize = const Size(430, 932);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    final state = _FakeBackendState();
    const vendorUser = AppUser(
      id: 2,
      name: 'Ustad Ramkishan',
      email: 'vendor@riyanshliving.in',
      phone: '9826011111',
      primaryRole: 'vendor',
      roles: ['vendor'],
      vendorProfile: VendorSummary(
        id: 5,
        vendorCode: 'RL-VND-0005',
        businessName: 'Jodhpur Woodcraft Atelier',
        approvalStatus: 'approved',
        kycStatus: 'verified',
      ),
    );
    final appState = _createTestAppState(state, vendorUser);

    await tester.pumpWidget(_wrapWithRouter(appState, initialLocation: '/vendor-studio'));
    await tester.pumpAndSettle();

    expect(find.text('Vendor Operational Studio'), findsOneWidget);
    expect(find.text('RL-SUB-77'), findsOneWidget);
    expect(find.textContaining('Solid Sheesham Desk Stand'), findsOneWidget);

    // Verify Add Product feature is removed on Vendor App
    expect(find.textContaining('Add New Product'), findsNothing);

    // Accept Order (pending -> confirmed)
    await tester.tap(find.text('Accept Order'));
    await tester.pumpAndSettle();
    expect(state.vendorOrderStatus, 'confirmed');
    expect(find.text('Mark Ready to Pick'), findsOneWidget);

    // Mark Ready to Pick (confirmed -> processing)
    await tester.tap(find.text('Mark Ready to Pick'));
    await tester.pumpAndSettle();
    expect(state.vendorOrderStatus, 'processing');

    // Switch to Craft Catalog tab
    await tester.tap(find.text('Craft Catalog (1)'));
    await tester.pumpAndSettle();
    expect(find.text('Solid Sheesham Desk Stand'), findsOneWidget);

    // Switch to Graph & Reviews tab and verify Real-Time Chart & Review list render
    await tester.ensureVisible(find.text('Graph & Reviews (1)'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Graph & Reviews (1)'));
    await tester.pumpAndSettle();
    expect(find.text('Live Views, Likes & Reviews'), findsOneWidget);
    final vGraphScroll = find.byWidgetPredicate((w) => w is Scrollable && w.axisDirection == AxisDirection.down).first;
    await tester.scrollUntilVisible(find.text('Heirloom Wood Finish'), 200, scrollable: vGraphScroll);
    expect(find.text('Heirloom Wood Finish'), findsOneWidget);

    // Exercise Vendor Change Password & Delete Account in Vendor Studio
    final vendorScroll = find.byWidgetPredicate((w) => w is Scrollable && w.axisDirection == AxisDirection.down).first;
    await tester.scrollUntilVisible(find.text('Change Password'), 250, scrollable: vendorScroll);
    await tester.tap(find.text('Change Password'));
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextField, 'Current Password *'), 'Password@123');
    await tester.enterText(find.widgetWithText(TextField, 'New Password (8+ chars) *'), 'VendorPass#99');
    await tester.enterText(find.widgetWithText(TextField, 'Confirm New Password *'), 'VendorPass#99');
    await tester.tap(find.text('Update Password'));
    await tester.pumpAndSettle();
    expect(state.passwordChanges, 1);

    await tester.scrollUntilVisible(find.text('Delete Account'), 250, scrollable: vendorScroll);
    ScaffoldMessenger.of(tester.element(find.text('Delete Account'))).clearSnackBars();
    await tester.ensureVisible(find.text('Delete Account'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Delete Account'));
    await tester.pumpAndSettle();
    await tester.enterText(find.widgetWithText(TextField, 'Confirm Current Password *'), 'VendorPass#99');
    await tester.tap(find.text('Confirm Delete'));
    await tester.pumpAndSettle();
    expect(state.accountDeleted, isTrue);
  });
}
