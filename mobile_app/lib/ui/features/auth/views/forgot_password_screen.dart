import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/app_state.dart';
import '../../../core/theme.dart';

class ForgotPasswordScreen extends StatefulWidget {
  const ForgotPasswordScreen({super.key});

  @override
  State<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends State<ForgotPasswordScreen> {
  final _idCtrl = TextEditingController();
  final _codeCtrl = TextEditingController();
  final _pwdCtrl = TextEditingController();
  final _confirmCtrl = TextEditingController();
  String? _devHint;
  int _step = 1;
  int _resendCooldown = 0;
  bool _busy = false;
  bool _obscurePwd = true;
  Timer? _timer;

  @override
  void dispose() {
    _timer?.cancel();
    _idCtrl.dispose();
    _codeCtrl.dispose();
    _pwdCtrl.dispose();
    _confirmCtrl.dispose();
    super.dispose();
  }

  void _startCooldown() {
    _timer?.cancel();
    setState(() => _resendCooldown = 30);
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) {
        t.cancel();
        return;
      }
      if (_resendCooldown <= 1) {
        t.cancel();
        setState(() => _resendCooldown = 0);
      } else {
        setState(() => _resendCooldown--);
      }
    });
  }

  Future<void> _sendCode() async {
    if (_idCtrl.text.trim().isEmpty) {
      showAppSnack(context, 'Enter your registered email or mobile number.', isError: true);
      return;
    }
    setState(() => _busy = true);
    try {
      final res = await AppScope.of(context).authRepo.forgotPassword(_idCtrl.text);
      if (!mounted) return;
      _codeCtrl.clear();
      setState(() {
        _step = 2;
        _devHint = res.devResetCode;
      });
      _startCooldown();
      showAppSnack(context, res.message);
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _verifyOtp() async {
    if (_codeCtrl.text.trim().length < 6) {
      showAppSnack(context, 'Enter the 6-digit Email OTP.', isError: true);
      return;
    }
    setState(() => _busy = true);
    try {
      final msg = await AppScope.of(context).authRepo.verifyForgotPasswordOtp(
            identifier: _idCtrl.text,
            token: _codeCtrl.text,
          );
      if (!mounted) return;
      setState(() => _step = 3);
      showAppSnack(context, msg);
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _resetPassword() async {
    if (_pwdCtrl.text.length < 8) {
      showAppSnack(context, 'New password must be at least 8 characters.', isError: true);
      return;
    }
    if (_pwdCtrl.text != _confirmCtrl.text) {
      showAppSnack(context, 'Passwords do not match.', isError: true);
      return;
    }
    setState(() => _busy = true);
    try {
      final msg = await AppScope.of(context).authRepo.resetPassword(
            identifier: _idCtrl.text,
            token: _codeCtrl.text,
            password: _pwdCtrl.text,
            passwordConfirmation: _confirmCtrl.text,
          );
      if (mounted) {
        showAppSnack(context, msg);
        context.pop();
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final stepTitles = const ['1. Account', '2. Email OTP', '3. New Password'];

    return Scaffold(
      appBar: AppBar(title: const Text('Reset Password')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          Row(
            children: List.generate(3, (i) {
              final active = _step == i + 1;
              final done = _step > i + 1;
              return Expanded(
                child: Container(
                  margin: EdgeInsets.only(right: i < 2 ? 6 : 0),
                  padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 6),
                  decoration: BoxDecoration(
                    color: done
                        ? RiyanshTheme.forestGreen
                        : active
                            ? RiyanshTheme.terracotta
                            : RiyanshTheme.warmSurface,
                    borderRadius: BorderRadius.circular(8),
                    border: Border.all(color: RiyanshTheme.linenBorder),
                  ),
                  child: Text(
                    stepTitles[i],
                    textAlign: TextAlign.center,
                    style: TextStyle(
                      fontSize: 11,
                      fontWeight: FontWeight.w700,
                      color: (active || done) ? Colors.white : RiyanshTheme.textPrimary,
                    ),
                  ),
                ),
              );
            }),
          ),
          const SizedBox(height: 14),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(18),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    _step == 1
                        ? 'Enter your registered email or mobile number to receive a 6-digit Email OTP.'
                        : _step == 2
                            ? 'Enter the 6-digit Email OTP sent to your registered email inbox.'
                            : 'Email OTP verified! Set your strong new password below.',
                    style: const TextStyle(fontSize: 12.5),
                  ),
                  const SizedBox(height: 14),
                  TextField(
                    controller: _idCtrl,
                    enabled: _step == 1,
                    decoration: const InputDecoration(labelText: 'Registered Email or Mobile *'),
                  ),
                  const SizedBox(height: 12),
                  if (_step == 1)
                    ElevatedButton(
                      onPressed: _busy ? null : _sendCode,
                      child: Text(_busy ? 'Sending Email OTP...' : 'Send 6-Digit Email OTP →'),
                    )
                  else if (_step == 2) ...[
                    if (_devHint != null && _devHint!.isNotEmpty)
                      Container(
                        margin: const EdgeInsets.only(bottom: 10),
                        padding: const EdgeInsets.all(10),
                        decoration: BoxDecoration(
                          color: const Color(0xFFFFF8E1),
                          borderRadius: BorderRadius.circular(8),
                        ),
                        child: Text('Local Sandbox Email OTP: $_devHint', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                      ),
                    TextField(
                      controller: _codeCtrl,
                      keyboardType: TextInputType.number,
                      maxLength: 6,
                      decoration: const InputDecoration(
                        labelText: '6-Digit Email OTP *',
                        counterText: '',
                      ),
                    ),
                    const SizedBox(height: 12),
                    ElevatedButton(
                      onPressed: _busy ? null : _verifyOtp,
                      child: Text(_busy ? 'Verifying OTP...' : 'Verify Email OTP →'),
                    ),
                    const SizedBox(height: 6),
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        TextButton(
                          onPressed: _busy ? null : () => setState(() => _step = 1),
                          child: const Text('Change Account'),
                        ),
                        TextButton(
                          onPressed: (_busy || _resendCooldown > 0) ? null : _sendCode,
                          child: Text(_resendCooldown > 0 ? 'Resend in ${_resendCooldown}s' : 'Resend Email OTP'),
                        ),
                      ],
                    ),
                  ] else ...[
                    Container(
                      margin: const EdgeInsets.only(bottom: 12),
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFE8F5E9),
                        borderRadius: BorderRadius.circular(8),
                      ),
                      child: const Row(
                        children: [
                          Icon(Icons.verified_user, size: 18, color: RiyanshTheme.forestGreen),
                          SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              'Email OTP Verified • Set New Password',
                              style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: RiyanshTheme.forestGreen),
                            ),
                          ),
                        ],
                      ),
                    ),
                    TextField(
                      controller: _pwdCtrl,
                      obscureText: _obscurePwd,
                      decoration: InputDecoration(
                        labelText: 'New Password (min 8 chars) *',
                        suffixIcon: IconButton(
                          onPressed: () => setState(() => _obscurePwd = !_obscurePwd),
                          icon: Icon(_obscurePwd ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                        ),
                      ),
                    ),
                    const SizedBox(height: 10),
                    TextField(
                      controller: _confirmCtrl,
                      obscureText: _obscurePwd,
                      decoration: const InputDecoration(labelText: 'Confirm Password *'),
                    ),
                    const SizedBox(height: 14),
                    ElevatedButton(
                      onPressed: _busy ? null : _resetPassword,
                      child: Text(_busy ? 'Updating...' : 'Reset Password →'),
                    ),
                    TextButton(
                      onPressed: (_busy || _resendCooldown > 0) ? null : _sendCode,
                      child: Text(_resendCooldown > 0
                          ? 'Resend in ${_resendCooldown}s'
                          : 'Send a new email code'),
                    ),
                  ],
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
