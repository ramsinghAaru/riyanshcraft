import 'package:flutter/material.dart';

import '../../data/repositories/auth_repository.dart';
import '../../data/repositories/customer_repository.dart';
import '../../data/repositories/marketplace_repository.dart';
import '../../data/repositories/vendor_repository.dart';
import '../../data/services/api_client.dart';
import '../../data/services/firebase_push_registration.dart';
import '../../data/services/token_storage_service.dart';
import '../../domain/models/app_user.dart';
import '../../domain/models/commerce_models.dart';
import '../../domain/models/marketplace_models.dart';

class AppState extends ChangeNotifier {
  AppState({
    TokenStorageService? tokenStorage,
    ApiClient? apiClient,
  }) {
    final storage = tokenStorage ?? TokenStorageService();
    final client = apiClient ?? ApiClient(tokenStorage: storage);
    authRepo = AuthRepository(apiClient: client, tokenStorage: storage);
    marketplaceRepo = MarketplaceRepository(apiClient: client);
    customerRepo = CustomerRepository(apiClient: client);
    vendorRepo = VendorRepository(apiClient: client);
    push = FirebasePushRegistration(client, storage);
  }

  late final AuthRepository authRepo;
  late final MarketplaceRepository marketplaceRepo;
  late final CustomerRepository customerRepo;
  late final VendorRepository vendorRepo;
  late final FirebasePushRegistration push;

  AppUser? _user;
  AppUser? get user => _user;

  PlatformConfig _platform = const PlatformConfig();
  PlatformConfig get platform => _platform;

  CartSummary _cart = const CartSummary();
  CartSummary get cart => _cart;
  int get cartCount => _cart.itemCount;

  List<ProductItem> _wishlistItems = const [];
  List<ProductItem> get wishlistItems => _wishlistItems;
  Set<int> _wishlistIds = <int>{};
  int get wishlistCount => _wishlistIds.length;
  bool isWishlisted(int productId) => _wishlistIds.contains(productId);

  bool _initializing = true;
  bool get initializing => _initializing;

  Future<void> bootstrap() async {
    _initializing = true;
    notifyListeners();
    try {
      final results = await Future.wait([
        authRepo.restoreSession(),
        marketplaceRepo.fetchHome().then<HomeMarketplaceBundle?>((v) => v).catchError((_) => null),
      ]);
      _user = results[0] as AppUser?;
      final home = results[1] as HomeMarketplaceBundle?;
      if (home != null) {
        _platform = home.platform;
      }
      if (_user != null) {
        await Future.wait([
          refreshCart(),
          refreshWishlist(),
        ]);
      }
    } finally {
      _initializing = false;
      notifyListeners();
    }
  }

  void setPlatform(PlatformConfig next) {
    _platform = next;
    notifyListeners();
  }

  void setUser(AppUser? next) {
    _user = next;
    if (next == null) {
      _cart = const CartSummary();
      _wishlistItems = const [];
      _wishlistIds = <int>{};
    }
    notifyListeners();
  }

  Future<void> refreshSession() async {
    _user = await authRepo.restoreSession();
    if (_user != null) {
      await Future.wait([
        refreshCart(),
        refreshWishlist(),
      ]);
    } else {
      _cart = const CartSummary();
      _wishlistItems = const [];
      _wishlistIds = <int>{};
    }
    notifyListeners();
  }

  Future<void> refreshWishlist() async {
    if (_user == null) {
      _wishlistItems = const [];
      _wishlistIds = <int>{};
      notifyListeners();
      return;
    }
    try {
      final list = await customerRepo.fetchWishlist();
      _wishlistItems = list;
      _wishlistIds = list.map((p) => p.id).toSet();
      notifyListeners();
    } catch (_) {
      // Ignore transient wishlist refresh errors
    }
  }

  Future<bool?> toggleWishlist(int productId) async {
    if (_user == null) return null;
    final added = await customerRepo.toggleWishlist(productId);
    final nextIds = Set<int>.from(_wishlistIds);
    if (added) {
      nextIds.add(productId);
    } else {
      nextIds.remove(productId);
    }
    _wishlistIds = nextIds;
    notifyListeners();
    await refreshWishlist();
    return added;
  }

  Future<void> refreshCart() async {
    if (_user == null) {
      _cart = const CartSummary();
      notifyListeners();
      return;
    }
    try {
      _cart = await customerRepo.fetchCart();
      notifyListeners();
    } catch (_) {
      // Ignore transient cart refresh errors
    }
  }

  void setCart(CartSummary summary) {
    _cart = summary;
    notifyListeners();
  }

  Future<void> updateProfile({
    required String name,
    required String phone,
    String? city,
    String? state,
    String? pincode,
  }) async {
    _user = await authRepo.updateProfile(
      name: name,
      phone: phone,
      city: city,
      state: state,
      pincode: pincode,
    );
    notifyListeners();
  }

  Future<String> changePassword({
    required String currentPassword,
    required String password,
    required String passwordConfirmation,
  }) {
    return authRepo.changePassword(
      currentPassword: currentPassword,
      password: password,
      passwordConfirmation: passwordConfirmation,
    );
  }

  Future<String> deleteAccount({
    required String currentPassword,
    String? reason,
  }) async {
    final message = await authRepo.deleteAccount(
      currentPassword: currentPassword,
      reason: reason,
    );
    _user = null;
    _cart = const CartSummary();
    _wishlistItems = const [];
    _wishlistIds = <int>{};
    notifyListeners();
    return message;
  }

  Future<void> logout({bool allDevices = false}) async {
    await authRepo.logout(allDevices: allDevices);
    _user = null;
    _cart = const CartSummary();
    _wishlistItems = const [];
    _wishlistIds = <int>{};
    notifyListeners();
  }

  @override
  void dispose() {
    push.dispose();
    super.dispose();
  }
}

class AppScope extends InheritedNotifier<AppState> {
  const AppScope({
    super.key,
    required AppState appState,
    required super.child,
  }) : super(notifier: appState);

  static AppState of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<AppScope>();
    assert(scope != null, 'AppScope not found in widget tree.');
    return scope!.notifier!;
  }
}

void showAppSnack(BuildContext context, String message, {bool isError = false}) {
  ScaffoldMessenger.of(context).showSnackBar(
    SnackBar(
      content: Text(message),
      backgroundColor: isError ? const Color(0xFFBA1A1A) : const Color(0xFF10271D),
      behavior: SnackBarBehavior.floating,
    ),
  );
}
