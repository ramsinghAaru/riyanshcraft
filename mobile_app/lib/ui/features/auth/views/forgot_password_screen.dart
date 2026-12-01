import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/app_state.dart';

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
  bool _busy = false;

  @override
  void dispose() {
    _idCtrl.dispose();
    _codeCtrl.dispose();
    _pwdCtrl.dispose();
    _confirmCtrl.dispose();
    super.dispose();
  }

  Future<void> _sendCode() async {
    setState(() => _busy = true);
    try {
      final res = await AppScope.of(context).authRepo.forgotPassword(_idCtrl.text);
      setState(() {
        _step = 2;
        _devHint = res.devResetCode;
      });
      if (mounted) showAppSnack(context, res.message);
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _resetPassword() async {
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
    return Scaffold(
      appBar: AppBar(title: const Text('Reset Password')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(18),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    _step == 1
                        ? 'Enter your registered email or mobile number to receive a 6-digit Email OTP.'
                        : 'Enter the 6-digit Email OTP sent to your registered email address.',
                    style: const TextStyle(fontSize: 12),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: _idCtrl,
                    decoration: const InputDecoration(labelText: 'Registered Email or Mobile *'),
                  ),
                  const SizedBox(height: 12),
                  if (_step == 1)
                    ElevatedButton(
                      onPressed: _busy ? null : _sendCode,
                      child: Text(_busy ? 'Sending Email OTP...' : 'Send 6-Digit Email OTP →'),
                    )
                  else ...[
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
                      decoration: const InputDecoration(labelText: '6-Digit Email OTP *'),
                    ),
                    const SizedBox(height: 10),
                    TextField(controller: _pwdCtrl, obscureText: true, decoration: const InputDecoration(labelText: 'New Password (min 8 chars) *')),
                    const SizedBox(height: 10),
                    TextField(controller: _confirmCtrl, obscureText: true, decoration: const InputDecoration(labelText: 'Confirm Password *')),
                    const SizedBox(height: 12),
                    ElevatedButton(
                      onPressed: _busy ? null : _resetPassword,
                      child: Text(_busy ? 'Updating...' : 'Reset Password →'),
                    ),
                    TextButton(
                      onPressed: _busy ? null : () => setState(() => _step = 1),
                      child: const Text('Resend Email OTP'),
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
