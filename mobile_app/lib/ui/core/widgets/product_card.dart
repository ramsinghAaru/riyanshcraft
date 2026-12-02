import 'package:flutter/material.dart';

import '../../../domain/models/marketplace_models.dart';
import '../theme.dart';

class ProductCard extends StatelessWidget {
  const ProductCard({
    super.key,
    required this.product,
    required this.onTap,
    this.onAddToBag,
    this.onBuyNow,
    this.onToggleWishlist,
    this.isWishlisted = false,
  });

  final ProductItem product;
  final VoidCallback onTap;
  final VoidCallback? onAddToBag;
  final VoidCallback? onBuyNow;
  final VoidCallback? onToggleWishlist;
  final bool isWishlisted;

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
              aspectRatio: 1.12,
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
                  if (outOfStock)
                    Positioned(
                      top: 8,
                      left: 8,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(
                          color: Colors.black87,
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: const Text(
                          'OUT OF STOCK',
                          style: TextStyle(color: Colors.white, fontSize: 9.5, fontWeight: FontWeight.w700),
                        ),
                      ),
                    )
                  else if (discountPct > 0)
                    Positioned(
                      top: 8,
                      left: 8,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(
                          color: RiyanshTheme.terracotta,
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: Text(
                          '$discountPct% OFF',
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 9.5,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                    )
                  else
                    Positioned(
                      top: 8,
                      left: 8,
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(
                          color: RiyanshTheme.forestGreen,
                          borderRadius: BorderRadius.circular(6),
                        ),
                        child: const Text(
                          'ARTISAN MADE',
                          style: TextStyle(
                            color: Colors.white,
                            fontSize: 9,
                            fontWeight: FontWeight.w700,
                            letterSpacing: 0.4,
                          ),
                        ),
                      ),
                    ),
                  if (onToggleWishlist != null)
                    Positioned(
                      top: 8,
                      right: 8,
                      child: Material(
                        color: isWishlisted ? const Color(0xFFFFF0EE) : Colors.white.withValues(alpha: 0.94),
                        shape: CircleBorder(
                          side: BorderSide(
                            color: isWishlisted ? RiyanshTheme.danger.withValues(alpha: 0.35) : RiyanshTheme.linenBorder,
                          ),
                        ),
                        child: InkWell(
                          onTap: onToggleWishlist,
                          customBorder: const CircleBorder(),
                          child: SizedBox(
                            width: 30,
                            height: 30,
                            child: Icon(
                              isWishlisted ? Icons.favorite_rounded : Icons.favorite_border_rounded,
                              size: 16,
                              color: isWishlisted ? RiyanshTheme.danger : RiyanshTheme.textPrimary,
                            ),
                          ),
                        ),
                      ),
                    ),
                ],
              ),
            ),
            Expanded(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(10, 8, 10, 8),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (product.shop?.name != null)
                      Text(
                        product.shop!.name.toUpperCase(),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(
                          fontSize: 9.5,
                          letterSpacing: 0.5,
                          fontWeight: FontWeight.w700,
                          color: RiyanshTheme.terracotta,
                        ),
                      ),
                    const SizedBox(height: 2),
                    Text(
                      product.name,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: RiyanshTheme.serifHeading(13.5, height: 1.22),
                    ),
                    const Spacer(),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Text(
                                RiyanshTheme.formatInr(product.displayPrice),
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  fontSize: 13.5,
                                  fontWeight: FontWeight.w700,
                                  color: RiyanshTheme.terracotta,
                                ),
                              ),
                              if (hasDiscount)
                                Text(
                                  RiyanshTheme.formatInr(product.displayMrp),
                                  maxLines: 1,
                                  overflow: TextOverflow.ellipsis,
                                  style: const TextStyle(
                                    fontSize: 10,
                                    color: RiyanshTheme.textMuted,
                                    decoration: TextDecoration.lineThrough,
                                  ),
                                ),
                              const Text(
                                'Free Shipping (₹0)',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(
                                  fontSize: 9.5,
                                  fontWeight: FontWeight.w600,
                                  color: RiyanshTheme.forestGreen,
                                ),
                              ),
                            ],
                          ),
                        ),
                        if (!outOfStock && (onAddToBag != null || onBuyNow != null))
                          Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              if (onAddToBag != null)
                                Tooltip(
                                  message: 'Add to Bag',
                                  child: Material(
                                    color: RiyanshTheme.forestGreen,
                                    borderRadius: BorderRadius.circular(8),
                                    child: InkWell(
                                      onTap: onAddToBag,
                                      borderRadius: BorderRadius.circular(8),
                                      child: const SizedBox(
                                        width: 32,
                                        height: 32,
                                        child: Icon(
                                          Icons.shopping_bag_outlined,
                                          size: 16,
                                          color: Colors.white,
                                        ),
                                      ),
                                    ),
                                  ),
                                ),
                              if (onAddToBag != null && onBuyNow != null) const SizedBox(width: 5),
                              if (onBuyNow != null)
                                Tooltip(
                                  message: 'Buy Now',
                                  child: Material(
                                    color: RiyanshTheme.terracotta,
                                    borderRadius: BorderRadius.circular(8),
                                    child: InkWell(
                                      onTap: onBuyNow,
                                      borderRadius: BorderRadius.circular(8),
                                      child: const SizedBox(
                                        width: 32,
                                        height: 32,
                                        child: Icon(
                                          Icons.flash_on_rounded,
                                          size: 16,
                                          color: Colors.white,
                                        ),
                                      ),
                                    ),
                                  ),
                                ),
                            ],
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
