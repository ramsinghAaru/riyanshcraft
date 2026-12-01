import 'package:flutter/foundation.dart';

import '../../../../data/repositories/marketplace_repository.dart';
import '../../../../domain/models/marketplace_models.dart';

class HomeViewModel extends ChangeNotifier {
  HomeViewModel({required MarketplaceRepository marketplaceRepository})
      : _repo = marketplaceRepository;

  final MarketplaceRepository _repo;

  bool _loading = true;
  bool get loading => _loading;

  String? _error;
  String? get error => _error;

  HomeMarketplaceBundle? _bundle;
  HomeMarketplaceBundle? get bundle => _bundle;

  Future<void> load() async {
    _loading = true;
    _error = null;
    notifyListeners();
    try {
      _bundle = await _repo.fetchHome();
    } catch (e) {
      _error = e.toString();
    } finally {
      _loading = false;
      notifyListeners();
    }
  }
}
