import 'package:flutter/material.dart';

import '../../../domain/models/marketplace_models.dart';
import '../theme.dart';

class ProductCard extends StatelessWidget {
  const ProductCard({
    super.key,
    required this.product,
    required this.onTap,
    this.onAddToBag,
  });

  final ProductItem product;
  final VoidCallback onTap;
  final VoidCallback? onAddToBag;

  @override
  Widget build(BuildContext context) {
    final hasDiscount = product.displayMrp > product.displayPrice;
    final discountPct = hasDiscount
        ? (((product.displayMrp - product.displayPrice) / product.displayMrp) * 100).round()
        : 0;
    final outOfStock = product.stockQuantity <= 0 || product.status != 'active';

    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            AspectRatio(
              aspectRatio: 1.08,
              child: Stack(
                fit: StackFit.expand,
                children: [
                  if (product.primaryImageUrl.isNotEmpty)
                    Image.network(
                      product.primaryImageUrl,
                      fit: BoxFit.cover,
                      errorBuilder: (_, __, ___) => _imagePlaceholder(),
                    )
                  else
                    _imagePlaceholder(),
                  if (discountPct > 0)
                    Positioned(
                      top: 8,
                      left: 8,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
                        decoration: BoxDecoration(
                          color: RiyanshTheme.terracotta,
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: Text(
                          '$discountPct% OFF',
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 10,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                    ),
                  if (outOfStock)
                    Positioned(
                      bottom: 8,
                      left: 8,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(
                          color: Colors.black87,
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: const Text(
                          'Out of Stock',
                          style: TextStyle(color: Colors.white, fontSize: 10, fontWeight: FontWeight.w600),
                        ),
                      ),
                    ),
                ],
              ),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.all(10),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (product.shop?.name != null)
                      Text(
                        product.shop!.name,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontSize: 10,
                          fontWeight: FontWeight.w700,
                          color: RiyanshTheme.terracotta,
                        ),
                      ),
                    const SizedBox(height: 2),
                    Text(
                      product.name,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        fontSize: 13,
                        fontWeight: FontWeight.w600,
                        color: RiyanshTheme.textPrimary,
                        height: 1.25,
                      ),
                    ),
                    const Spacer(),
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.baseline,
                      textBaseline: TextBaseline.alphabetic,
                      children: [
                        Text(
                          RiyanshTheme.formatInr(product.displayPrice),
                          style: const TextStyle(
                            fontSize: 14,
                            fontWeight: FontWeight.w700,
                            color: RiyanshTheme.forestGreen,
                          ),
                        ),
                        if (hasDiscount) ...[
                          const SizedBox(width: 5),
                          Flexible(
                            child: Text(
                              RiyanshTheme.formatInr(product.displayMrp),
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                fontSize: 11,
                                color: RiyanshTheme.textMuted,
                                decoration: TextDecoration.lineThrough,
                              ),
                            ),
                          ),
                        ],
                      ],
                    ),
                    const SizedBox(height: 4),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        const Text(
                          'Free Shipping',
                          style: TextStyle(
                            fontSize: 10,
                            fontWeight: FontWeight.w600,
                            color: RiyanshTheme.forestAccent,
                          ),
                        ),
                        if (onAddToBag != null && !outOfStock)
                          InkWell(
                            onTap: onAddToBag,
                            borderRadius: BorderRadius.circular(6),
                            child: Container(
                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                              decoration: BoxDecoration(
                                color: RiyanshTheme.mintPill,
                                borderRadius: BorderRadius.circular(6),
                              ),
                              child: const Text(
                                '+ Bag',
                                style: TextStyle(
                                  fontSize: 10,
                                  fontWeight: FontWeight.w700,
                                  color: RiyanshTheme.forestGreen,
                                ),
                              ),
                            ),
                          ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _imagePlaceholder() {
    return Container(
      color: RiyanshTheme.warmSurface,
      alignment: Alignment.center,
      child: Image.asset(
        'assets/images/riyansh-logo.png',
        width: 54,
        fit: BoxFit.contain,
      ),
    );
  }
}
