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

class _RiyanshLivingAppState extends State<RiyanshLivingApp> {
  late final AppState _appState;
  late final GoRouter _router;

  @override
  void initState() {
    super.initState();
    _appState = widget.appState ?? AppState();
    _router = buildAppRouter();
    if (widget.autoBootstrap) {
      _appState.bootstrap();
    }
  }

  @override
  void dispose() {
    if (widget.appState == null) {
      _appState.dispose();
    }
    _router.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScope(
      appState: _appState,
      child: MaterialApp.router(
        title: 'RIYANSH LIVING',
        debugShowCheckedModeBanner: false,
        theme: RiyanshTheme.buildLightTheme(),
        routerConfig: _router,
      ),
    );
  }
}
