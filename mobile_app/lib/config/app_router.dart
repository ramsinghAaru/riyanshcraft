import 'package:go_router/go_router.dart';

import '../ui/features/account/views/account_screen.dart';
import '../ui/features/account/views/track_order_screen.dart';
import '../ui/features/account/views/wishlist_screen.dart';
import '../ui/features/auth/views/customer_register_screen.dart';
import '../ui/features/auth/views/forgot_password_screen.dart';
import '../ui/features/auth/views/login_screen.dart';
import '../ui/features/auth/views/vendor_register_screen.dart';
import '../ui/features/cart/views/cart_checkout_screen.dart';
import '../ui/features/catalog/views/catalog_screen.dart';
import '../ui/features/catalog/views/product_detail_screen.dart';
import '../ui/features/catalog/views/shops_directory_screen.dart';
import '../ui/features/home/views/home_screen.dart';
import '../ui/features/info/views/cms_page_screen.dart';
import '../ui/features/info/views/help_desk_screen.dart';
import '../ui/features/shell/views/main_shell_screen.dart';
import '../ui/features/vendor/views/vendor_studio_screen.dart';

GoRouter buildAppRouter() {
  return GoRouter(
    initialLocation: '/',
    routes: [
      StatefulShellRoute.indexedStack(
        builder: (context, state, navigationShell) {
          return MainShellScreen(navigationShell: navigationShell);
        },
        branches: [
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/',
                builder: (context, state) => const HomeScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/catalog',
                builder: (context, state) => CatalogScreen(
                  initialQuery: state.uri.queryParameters['q'] ?? '',
                  initialCategory: state.uri.queryParameters['category'] ?? '',
                ),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/cart',
                builder: (context, state) => const CartCheckoutScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/wishlist',
                builder: (context, state) => const WishlistScreen(),
              ),
            ],
          ),
          StatefulShellBranch(
            routes: [
              GoRoute(
                path: '/account',
                builder: (context, state) => const AccountScreen(),
              ),
            ],
          ),
        ],
      ),
      GoRoute(
        path: '/products/:slug',
        builder: (context, state) => ProductDetailScreen(slug: state.pathParameters['slug']!),
      ),
      GoRoute(
        path: '/shops',
        builder: (context, state) => const ShopsDirectoryScreen(),
      ),
      GoRoute(
        path: '/login',
        builder: (context, state) => const LoginScreen(),
      ),
      GoRoute(
        path: '/register/customer',
        builder: (context, state) => const CustomerRegisterScreen(),
      ),
      GoRoute(
        path: '/register/vendor',
        builder: (context, state) => const VendorRegisterScreen(),
      ),
      GoRoute(
        path: '/forgot-password',
        builder: (context, state) => const ForgotPasswordScreen(),
      ),
      GoRoute(
        path: '/vendor-studio',
        builder: (context, state) => const VendorStudioScreen(),
      ),
      GoRoute(
        path: '/track-order',
        builder: (context, state) => const TrackOrderScreen(),
      ),
      GoRoute(
        path: '/help-desk',
        builder: (context, state) => const HelpDeskScreen(),
      ),
      GoRoute(
        path: '/faq',
        builder: (context, state) => const HelpDeskScreen(),
      ),
      GoRoute(
        path: '/how-it-works',
        builder: (context, state) => const CmsPageScreen(slug: 'how-it-works'),
      ),
      GoRoute(
        path: '/pages/:slug',
        builder: (context, state) => CmsPageScreen(slug: state.pathParameters['slug']!),
      ),
    ],
  );
}
