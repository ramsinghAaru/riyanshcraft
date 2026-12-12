import 'dart:async';
import 'dart:io';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api_client.dart';
import 'token_storage_service.dart';

class FirebasePushRegistration extends ChangeNotifier {
  FirebasePushRegistration(this._api, this._tokens);

  static const _androidBoot =
      MethodChannel('in.riyanshliving.app/firebase_push');

  final ApiClient _api;
  final TokenStorageService _tokens;

  int? _userId;
  int _generation = 0;
  String? _session;
  Map<String, dynamic>? _config;
  StreamSubscription<String>? _registeredInstallation;
  StreamSubscription<RemoteMessage>? _foreground;
  StreamSubscription<RemoteMessage>? _opened;
  Future<void> _subscriptionCleanup = Future<void>.value();
  bool _busy = false;
  bool _enabled = false;
  bool _disposed = false;

  void Function(String title, String? body)? onForeground;
  VoidCallback? onOpened;

  bool get available => _config?['enabled'] == true;
  bool get busy => _busy;
  bool get enabled => _enabled;

  String get _platform => Platform.isIOS ? 'ios' : 'android';
  String get _devicePath => '/auth/push-device';
  String get _preferenceKey => 'firebase_push_enabled_$_userId';

  void updateUser(int? userId) {
    if (_disposed || _userId == userId) return;
    _userId = userId;
    _generation++;
    _session = null;
    _config = null;
    _enabled = false;
    _busy = false;
    _clearSubscriptions();
    notifyListeners();
    unawaited(refresh());
  }

  Future<void> refresh() async {
    if (_disposed ||
        _busy ||
        _userId == null ||
        (!Platform.isAndroid && !Platform.isIOS)) return;

    final generation = _generation;
    _busy = true;
    notifyListeners();
    try {
      final session = await _tokens.readToken();
      if (!_isCurrent(generation) || session == null) return;
      _session = session;
      final configuration = await _api
          .get('/push/firebase-config', query: {'platform': _platform});
      if (!_isCurrent(generation) || session != _session) return;

      final configChanged =
          configuration['configuration_id'] != _config?['configuration_id'];
      _config = configuration;
      if (!available) {
        _enabled = false;
        _clearSubscriptions();
        return;
      }

      final prefs = await SharedPreferences.getInstance();
      if (!_isCurrent(generation)) return;
      final optedIn = prefs.getBool(_preferenceKey) ?? false;
      if (configChanged) {
        _enabled = false;
        _clearSubscriptions();
      }
      if (optedIn && !_enabled) {
        await _register(generation, session, requestPermission: false);
      }
    } catch (_) {
      // Push registration can be retried in Account and does not block sign-in.
    } finally {
      if (_isCurrent(generation)) {
        _busy = false;
        notifyListeners();
      }
    }
  }

  Future<void> setEnabled(bool next) async {
    final session = _session;
    if (_disposed || _busy || !available || session == null) return;

    final generation = _generation;
    final preferenceKey = _preferenceKey;
    _busy = true;
    notifyListeners();
    try {
      final prefs = await SharedPreferences.getInstance();
      if (!_isCurrent(generation)) return;

      if (next) {
        await _register(generation, session, requestPermission: true);
        if (_isCurrent(generation) && _enabled)
          await prefs.setBool(preferenceKey, true);
      } else {
        await _api.delete(_devicePath, authToken: session);
        if (!_isCurrent(generation)) return;
        _enabled = false;
        _clearSubscriptions();
        await prefs.remove(preferenceKey);
      }
    } finally {
      if (_isCurrent(generation)) {
        _busy = false;
        notifyListeners();
      }
    }
  }

  Future<void> _register(int generation, String session,
      {required bool requestPermission}) async {
    final config = _config!;
    final options = Map<String, String>.from(config['options'] as Map);
    final configurationId = config['configuration_id'] as String;

    if (Platform.isAndroid) {
      await _androidBoot.invokeMethod<void>('savePublicOptions', options);
    }
    if (Firebase.apps.isNotEmpty &&
        Firebase.app().options.appId != options['appId']) {
      throw StateError(
          'Firebase settings changed. Close and reopen the app to enable notifications.');
    }
    await Firebase.initializeApp(
      options: FirebaseOptions(
        apiKey: options['apiKey']!,
        appId: options['appId']!,
        messagingSenderId: options['messagingSenderId']!,
        projectId: options['projectId']!,
        iosBundleId: options['iosBundleId'],
      ),
    );
    if (!_isCurrent(generation)) return;

    final messaging = FirebaseMessaging.instance;
    final settings = requestPermission
        ? await messaging.requestPermission()
        : await messaging.getNotificationSettings();
    if (!_isCurrent(generation)) return;
    if (settings.authorizationStatus != AuthorizationStatus.authorized &&
        settings.authorizationStatus != AuthorizationStatus.provisional) {
      _enabled = false;
      _clearSubscriptions();
      if (requestPermission) {
        throw StateError(
            'Allow notifications in your device settings to enable push.');
      }
      return;
    }

    if (Platform.isIOS) await messaging.setAutoInitEnabled(true);
    if (Platform.isIOS && await messaging.getAPNSToken() == null) {
      if (requestPermission) {
        throw StateError(
            'Apple push registration is still pending. Try again shortly.');
      }
      return;
    }
    if (!_isCurrent(generation)) return;
    _clearSubscriptions();
    await _subscriptionCleanup;
    if (!_isCurrent(generation)) return;

    final registered = Completer<void>();
    _registeredInstallation =
        messaging.onRegistered.listen((installationId) async {
      if (!_isCurrent(generation) ||
          (registered.isCompleted && (!_enabled || _busy))) return;
      try {
        await _sendInstallation(installationId, configurationId, session);
        if (!registered.isCompleted) registered.complete();
      } catch (error, stackTrace) {
        if (!registered.isCompleted) {
          registered.completeError(error, stackTrace);
        } else if (_isCurrent(generation)) {
          _enabled = false;
          notifyListeners();
        }
      }
    });
    try {
      await Future.wait([
        messaging.register(),
        registered.future.timeout(const Duration(seconds: 15)),
      ], eagerError: true);
    } catch (_) {
      if (_isCurrent(generation)) _clearSubscriptions();
      rethrow;
    }
    if (!_isCurrent(generation)) return;

    _enabled = true;
    _foreground = FirebaseMessaging.onMessage.listen((message) {
      final notification = message.notification;
      if (_isCurrent(generation) && _enabled && notification?.title != null) {
        onForeground?.call(notification!.title!, notification.body);
      }
    });
    _opened = FirebaseMessaging.onMessageOpenedApp.listen((_) {
      if (_isCurrent(generation) && _enabled) onOpened?.call();
    });
    final initial = await messaging.getInitialMessage();
    if (initial != null && _isCurrent(generation) && _enabled) onOpened?.call();
  }

  Future<void> _sendInstallation(
      String installationId, String configurationId, String session) async {
    await _api.put(_devicePath, authToken: session, body: {
      'installation_id': installationId,
      'platform': _platform,
      'configuration_id': configurationId,
    });
  }

  bool _isCurrent(int generation) => !_disposed && generation == _generation;

  void _clearSubscriptions() {
    final cancellations = [
      _subscriptionCleanup,
      if (_registeredInstallation != null) _registeredInstallation!.cancel(),
      if (_foreground != null) _foreground!.cancel(),
      if (_opened != null) _opened!.cancel(),
    ];
    _registeredInstallation = null;
    _foreground = null;
    _opened = null;
    _subscriptionCleanup = Future.wait(cancellations);
  }

  @override
  void dispose() {
    _disposed = true;
    _clearSubscriptions();
    super.dispose();
  }
}
