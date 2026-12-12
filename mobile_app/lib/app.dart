import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import 'config/app_router.dart';
import 'ui/core/app_state.dart';
import 'ui/core/theme.dart';

class RiyanshLivingApp extends StatefulWidget {
  const RiyanshLivingApp({
    super.key,
    this.appState,
    this.autoBootstrap = true,
  });

  final AppState? appState;
  final bool autoBootstrap;

  @override
  State<RiyanshLivingApp> createState() => _RiyanshLivingAppState();
}

class _RiyanshLivingAppState extends State<RiyanshLivingApp> with WidgetsBindingObserver {
  late final AppState _appState;
  late final GoRouter _router;
  final _messenger = GlobalKey<ScaffoldMessengerState>();

  @override
  void initState() {
    super.initState();
    _appState = widget.appState ?? AppState();
    _router = buildAppRouter();
    WidgetsBinding.instance.addObserver(this);
    _appState.addListener(_syncPushUser);
    _appState.push.onForeground = (title, body) {
      _messenger.currentState?.showSnackBar(
        SnackBar(content: Text(body == null || body.isEmpty ? title : '$title\n$body')),
      );
    };
    _appState.push.onOpened = () => _router.go('/account');
    _syncPushUser();
    if (widget.autoBootstrap) {
      _appState.bootstrap();
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _appState.removeListener(_syncPushUser);
    _appState.push.onForeground = null;
    _appState.push.onOpened = null;
    if (widget.appState == null) {
      _appState.dispose();
    }
    _router.dispose();
    super.dispose();
  }

  void _syncPushUser() {
    _appState.push.updateUser(_appState.user?.id);
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) _appState.push.refresh();
  }

  @override
  Widget build(BuildContext context) {
    return AppScope(
      appState: _appState,
      child: MaterialApp.router(
        title: 'RIYANSH LIVING',
        scaffoldMessengerKey: _messenger,
        debugShowCheckedModeBanner: false,
        theme: RiyanshTheme.buildLightTheme(),
        routerConfig: _router,
      ),
    );
  }
}
