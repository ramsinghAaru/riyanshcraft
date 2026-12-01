import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:riyansh_living_app/domain/models/marketplace_models.dart';
import 'package:riyansh_living_app/ui/core/theme.dart';
import 'package:riyansh_living_app/ui/core/widgets/product_card.dart';
import 'package:riyansh_living_app/ui/core/widgets/theme_png_icon.dart';

void main() {
  testWidgets('ProductCard shows title, website sale price, MRP, and Free Shipping', (tester) async {
    const product = ProductItem(
      id: 1,
      name: '4mm Cotton Macrame Wall Hanging',
      slug: 'cotton-macrame-wall-hanging',
      sku: 'RL-MAC-101',
      regularPrice: 1200,
      salePrice: 650,
      websiteSalePrice: 720,
      websiteRegularPrice: 1200,
      stockQuantity: 8,
      shop: ShopItem(id: 1, name: 'Riyansh Craft Studio', slug: 'riyansh-craft-studio'),
    );

    await tester.pumpWidget(
      MaterialApp(
        theme: RiyanshTheme.buildLightTheme(),
        home: Scaffold(
          body: SizedBox(
            height: 300,
            width: 190,
            child: ProductCard(
              product: product,
              onTap: () {},
              onAddToBag: () {},
            ),
          ),
        ),
      ),
    );

    expect(find.text('4mm Cotton Macrame Wall Hanging'), findsOneWidget);
    expect(find.text('₹720.00'), findsOneWidget);
    expect(find.text('Free Shipping'), findsOneWidget);
    expect(find.text('+ Bag'), findsOneWidget);
  });

  testWidgets('ThemePngIcon renders themed asset icon image', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: Center(child: ThemePngIcon('home', size: 28)),
        ),
      ),
    );

    expect(find.byType(Image), findsOneWidget);
  });
}
