import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/theme_png_icon.dart';

class MainShellScreen extends StatelessWidget {
  const MainShellScreen({
    super.key,
    required this.navigationShell,
  });

  final StatefulNavigationShell navigationShell;

  @override
  Widget build(BuildContext context) {
    final appState = AppScope.of(context);
    final user = appState.user;

    return Scaffold(
      body: navigationShell,
      bottomNavigationBar: Container(
        decoration: const BoxDecoration(
          color: Colors.white,
          border: Border(top: BorderSide(color: RiyanshTheme.linenBorder, width: 0.9)),
        ),
        child: NavigationBar(
          backgroundColor: Colors.white,
          indicatorColor: RiyanshTheme.mintPill,
          selectedIndex: navigationShell.currentIndex,
        onDestinationSelected: (idx) {
          navigationShell.goBranch(
            idx,
            initialLocation: idx == navigationShell.currentIndex,
          );
        },
        destinations: [
          const NavigationDestination(
            icon: Opacity(opacity: 0.78, child: ThemePngIcon('home', size: 24)),
            selectedIcon: ThemePngIcon('home', size: 26),
            label: 'Home',
          ),
          const NavigationDestination(
            icon: Opacity(opacity: 0.78, child: ThemePngIcon('categories', size: 24)),
            selectedIcon: ThemePngIcon('categories', size: 26),
            label: 'Catalog',
          ),
          NavigationDestination(
            icon: Badge.count(
              count: appState.cartCount,
              isLabelVisible: appState.cartCount > 0,
              backgroundColor: RiyanshTheme.terracotta,
              child: const Opacity(opacity: 0.78, child: ThemePngIcon('bag', size: 24)),
            ),
            selectedIcon: Badge.count(
              count: appState.cartCount,
              isLabelVisible: appState.cartCount > 0,
              backgroundColor: RiyanshTheme.terracotta,
              child: const ThemePngIcon('bag', size: 26),
            ),
            label: 'Bag',
          ),
          NavigationDestination(
            icon: Badge.count(
              count: appState.wishlistCount,
              isLabelVisible: appState.wishlistCount > 0,
              backgroundColor: RiyanshTheme.danger,
              child: const Icon(Icons.favorite_outline_rounded, size: 24, color: RiyanshTheme.textSecondary),
            ),
            selectedIcon: Badge.count(
              count: appState.wishlistCount,
              isLabelVisible: appState.wishlistCount > 0,
              backgroundColor: RiyanshTheme.danger,
              child: const Icon(Icons.favorite_rounded, size: 26, color: RiyanshTheme.forestGreen),
            ),
            label: 'Wishlist',
          ),
          NavigationDestination(
            icon: Opacity(
              opacity: 0.78,
              child: ThemePngIcon(user?.isVendor == true ? 'shops' : 'account', size: 24),
            ),
            selectedIcon: ThemePngIcon(user?.isVendor == true ? 'shops' : 'account', size: 26),
            label: user?.isVendor == true ? 'Studio' : 'Account',
          ),
        ],
        ),
      ),
    );
  }
}
