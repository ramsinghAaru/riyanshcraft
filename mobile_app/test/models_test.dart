import 'package:flutter_test/flutter_test.dart';
import 'package:riyansh_living_app/config/app_config.dart';
import 'package:riyansh_living_app/domain/models/app_user.dart';
import 'package:riyansh_living_app/domain/models/commerce_models.dart';
import 'package:riyansh_living_app/domain/models/marketplace_models.dart';

void main() {
  test('AppConfig builds production riyanshliving.in API and media URLs', () {
    expect(AppConfig.apiBaseUrl, 'https://riyanshliving.in/api/v1');
    expect(
      AppConfig.resolveMediaUrl('/images/riyansh-logo.png'),
      'https://riyanshliving.in/images/riyansh-logo.png',
    );
  });

  test('ProductItem parses website sale price and MRP safely', () {
    final item = ProductItem.fromJson({
      'id': 42,
      'name': 'Solid Sheesham Desk Stand',
      'slug': 'solid-sheesham-desk-stand',
      'sku': 'RL-WOOD-01',
      'regular_price': '999.00',
      'sale_price': 500,
      'website_sale_price': 570,
      'website_regular_price': 999,
      'stock_quantity': 12,
      'weight_grams': 850,
    });

    expect(item.displayPrice, 570.0);
    expect(item.displayMrp, 999.0);
    expect(item.stockQuantity, 12);
  });

  test('AppUser parses roles and vendor approval status', () {
    final user = AppUser.fromJson({
      'id': 5,
      'name': 'Craft Maker',
      'email': 'maker@riyanshliving.in',
      'phone': '9876543210',
      'primary_role': 'vendor',
      'roles': ['vendor'],
      'vendor_profile': {
        'id': 3,
        'vendor_code': 'RL-VND-0003',
        'business_name': 'Jaipur Craft Loom',
        'approval_status': 'approved',
        'kyc_status': 'verified',
      },
    });

    expect(user.isVendor, isTrue);
    expect(user.vendorProfile?.isApproved, isTrue);
  });

  test('CustomerOrder parses ordered items, product slug, and fulfillment step', () {
    final order = CustomerOrder.fromJson({
      'id': 11,
      'order_number': 'RL-ORD-2026-0011',
      'order_status': 'shipped',
      'payment_status': 'paid',
      'payment_method': 'cashfree',
      'grand_total': 1250,
      'vendor_orders': [
        {
          'id': 21,
          'sub_order_number': 'RL-SUB-21',
          'status': 'shipped',
          'shop': {'name': 'Indore Woodcraft'},
          'shipment': {
            'courier_name': 'Shiprocket',
            'tracking_number': 'AWB123456',
            'status': 'in_transit',
          },
          'items': [
            {
              'id': 31,
              'product_id': 9,
              'product_name': 'Sheesham Bowl',
              'variant_name': 'Natural Walnut',
              'quantity': 2,
              'unit_price': 625,
              'line_total': 1250,
              'product': {'id': 9, 'slug': 'sheesham-bowl'},
            },
          ],
        },
      ],
    });

    expect(order.vendorOrders.length, 1);
    expect(order.vendorOrders.first.stepIndex, 4);
    expect(order.vendorOrders.first.items.length, 1);
    expect(order.vendorOrders.first.items.first.productSlug, 'sheesham-bowl');
    expect(order.vendorOrders.first.items.first.quantity, 2);
  });
}
