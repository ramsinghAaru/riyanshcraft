import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../app_state.dart';
import '../theme.dart';
import 'theme_png_icon.dart';

class BrandAppBar extends StatelessWidget implements PreferredSizeWidget {
  const BrandAppBar({
    super.key,
    this.title,
    this.showBag = true,
  });

  final String? title;
  final bool showBag;

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);

  @override
  Widget build(BuildContext context) {
    final appState = AppScope.of(context);
    return AppBar(
      titleSpacing: 16,
      title: Row(
        children: [
          ClipRRect(
            borderRadius: BorderRadius.circular(8),
            child: Image.asset('assets/images/app_icon.png', width: 32, height: 32, fit: BoxFit.cover),
          ),
          const SizedBox(width: 10),
          Flexible(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  title ?? appState.platform.marketplaceName,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w700,
                    color: RiyanshTheme.forestGreen,
                  ),
                ),
                const Text(
                  'Handmade Indian Atelier',
                  style: TextStyle(
                    fontSize: 10,
                    fontWeight: FontWeight.w600,
                    color: RiyanshTheme.terracotta,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
      actions: [
        IconButton(
          icon: const ThemePngIcon('support', size: 24),
          tooltip: 'Help Desk & FAQs',
          onPressed: () => context.push('/help-desk'),
        ),
        if (showBag)
          IconButton(
            tooltip: 'Shopping Bag',
            onPressed: () => context.go('/cart'),
            icon: Badge.count(
              count: appState.cartCount,
              isLabelVisible: appState.cartCount > 0,
              backgroundColor: RiyanshTheme.terracotta,
              child: const ThemePngIcon('bag', size: 24),
            ),
          ),
        const SizedBox(width: 4),
      ],
    );
  }
}
