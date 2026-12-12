import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/address_lines_fields.dart';
import '../../../core/widgets/india_state_city_fields.dart';

class CustomerRegisterScreen extends StatefulWidget {
  const CustomerRegisterScreen({super.key});

  @override
  State<CustomerRegisterScreen> createState() => _CustomerRegisterScreenState();
}

class _CustomerRegisterScreenState extends State<CustomerRegisterScreen> {
  final _nameCtrl = TextEditingController();
  final _emailCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _dobCtrl = TextEditingController();
  final _pwdCtrl = TextEditingController();
  final _confirmCtrl = TextEditingController();
  final _pinCtrl = TextEditingController();
  final _addressCtrl = TextEditingController();
  final _address2Ctrl = TextEditingController();
  final _otpCtrl = TextEditingController();
  String _cityValue = '';
  String _stateValue = '';
  String? _devOtpHint;
  int _step = 1;
  int _resendCooldown = 0;
  bool _busy = false;
  Timer? _timer;

  @override
  void dispose() {
    _timer?.cancel();
    for (final c in [
      _nameCtrl,
      _emailCtrl,
      _phoneCtrl,
      _dobCtrl,
      _pwdCtrl,
      _confirmCtrl,
      _pinCtrl,
      _addressCtrl,
      _address2Ctrl,
      _otpCtrl,
    ]) {
      c.dispose();
    }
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

  Future<void> _pickDob() async {
    final now = DateTime.now();
    final maxAdult = DateTime(now.year - 18, now.month, now.day);
    final picked = await showDatePicker(
      context: context,
      initialDate: DateTime(now.year - 25, 1, 1),
      firstDate: DateTime(1920),
      lastDate: maxAdult,
    );
    if (picked != null) {
      final y = picked.year.toString();
      final m = picked.month.toString().padLeft(2, '0');
      final d = picked.day.toString().padLeft(2, '0');
      _dobCtrl.text = '$y-$m-$d';
    }
  }

  bool _validateStep1() {
    if (_nameCtrl.text.trim().length < 2) {
      showAppSnack(context, 'Enter your full name.', isError: true);
      return false;
    }
    if (!_emailCtrl.text.contains('@')) {
      showAppSnack(context, 'Enter a valid email address.', isError: true);
      return false;
    }
    if (!RegExp(r'^[6-9]\d{9}$').hasMatch(_phoneCtrl.text.trim())) {
      showAppSnack(context, 'Enter a valid 10-digit Indian mobile number.', isError: true);
      return false;
    }
    if (_dobCtrl.text.trim().isEmpty) {
      showAppSnack(context, 'Select 18+ Date of Birth.', isError: true);
      return false;
    }
    if (_pwdCtrl.text.length < 8) {
      showAppSnack(context, 'Password must be at least 8 characters.', isError: true);
      return false;
    }
    if (_pwdCtrl.text != _confirmCtrl.text) {
      showAppSnack(context, 'Password and Confirm Password do not match.', isError: true);
      return false;
    }
    return true;
  }

  Future<void> _sendOtp() async {
    if (!_validateStep1()) return;
    final appState = AppScope.of(context);
    setState(() => _busy = true);
    try {
      final res = await appState.authRepo.sendSignupOtp(
        email: _emailCtrl.text,
        phone: _phoneCtrl.text,
        name: _nameCtrl.text,
        purpose: 'customer_signup',
      );
      if (!mounted) return;
      _otpCtrl.clear();
      setState(() {
        _step = 2;
        _devOtpHint = res.devOtp;
      });
      _startCooldown();
      showAppSnack(context, res.message);
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _verifyAndSubmit() async {
    if (_otpCtrl.text.trim().length < 6) {
      showAppSnack(context, 'Enter the 6-digit Email OTP.', isError: true);
      return;
    }
    final appState = AppScope.of(context);
    setState(() => _busy = true);
    try {
      final normAddr = AddressLinesFields.normalize(_addressCtrl.text, _address2Ctrl.text);
      final user = await appState.authRepo.registerCustomer(
        name: _nameCtrl.text,
        email: _emailCtrl.text,
        phone: _phoneCtrl.text,
        dateOfBirth: _dobCtrl.text,
        password: _pwdCtrl.text,
        passwordConfirmation: _confirmCtrl.text,
        acceptTerms: true,
        emailOtp: _otpCtrl.text.trim(),
        addressLine1: normAddr.line1,
        addressLine2: normAddr.line2,
        city: _cityValue,
        state: _stateValue,
        pincode: _pinCtrl.text,
      );
      appState.setUser(user);
      if (mounted) {
        showAppSnack(context, 'Email verified! Welcome to RIYANSH LIVING.');
        context.go('/');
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
      appBar: AppBar(title: const Text('Customer Sign Up')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            color: RiyanshTheme.warmSurface,
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: const [
                  Text('CUSTOMER REGISTRATION PROCESS', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: RiyanshTheme.terracotta)),
                  SizedBox(height: 6),
                  Text('1. Enter 18+ details, email & mobile number.\n2. Verify your email with a 6-digit Email OTP.\n3. Enjoy Free ₹0 checkout shipping & 7-day replacements.', style: TextStyle(fontSize: 12)),
                ],
              ),
            ),
          ),
          const SizedBox(height: 12),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: _step == 1
                  ? Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        TextField(controller: _nameCtrl, decoration: const InputDecoration(labelText: 'Full Name *')),
                        const SizedBox(height: 10),
                        TextField(controller: _emailCtrl, keyboardType: TextInputType.emailAddress, decoration: const InputDecoration(labelText: 'Email Address *')),
                        const SizedBox(height: 10),
                        TextField(controller: _phoneCtrl, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: '10-digit Mobile Number *')),
                        const SizedBox(height: 10),
                        TextField(
                          controller: _dobCtrl,
                          readOnly: true,
                          onTap: _pickDob,
                          decoration: const InputDecoration(
                            labelText: 'Date of Birth (18+ Only) *',
                            suffixIcon: Icon(Icons.calendar_today),
                          ),
                        ),
                        const SizedBox(height: 10),
                        AddressLinesFields(
                          line1Controller: _addressCtrl,
                          line2Controller: _address2Ctrl,
                          requiredLine1: false,
                        ),
                        const SizedBox(height: 10),
                        IndiaStateCityFields(
                          stateValue: _stateValue,
                          cityValue: _cityValue,
                          onStateChanged: (st) => setState(() => _stateValue = st),
                          onCityChanged: (c) => setState(() => _cityValue = c),
                        ),
                        const SizedBox(height: 10),
                        TextField(controller: _pinCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'PIN Code')),
                        const SizedBox(height: 10),
                        TextField(controller: _pwdCtrl, obscureText: true, decoration: const InputDecoration(labelText: 'Password (min 8 chars) *')),
                        const SizedBox(height: 10),
                        TextField(controller: _confirmCtrl, obscureText: true, decoration: const InputDecoration(labelText: 'Confirm Password *')),
                        const SizedBox(height: 14),
                        ElevatedButton(
                          onPressed: _busy ? null : _sendOtp,
                          child: Text(_busy ? 'Sending Email OTP...' : 'Continue & Send Email OTP →'),
                        ),
                      ],
                    )
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Container(
                          padding: const EdgeInsets.all(12),
                          decoration: BoxDecoration(
                            color: RiyanshTheme.warmSurface,
                            borderRadius: BorderRadius.circular(10),
                            border: Border.all(color: RiyanshTheme.linenBorder),
                          ),
                          child: Text(
                            'Enter the 6-digit verification OTP sent to ${_emailCtrl.text.trim()}',
                            style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
                          ),
                        ),
                        if (_devOtpHint != null && _devOtpHint!.isNotEmpty) ...[
                          const SizedBox(height: 10),
                          Container(
                            padding: const EdgeInsets.all(10),
                            decoration: BoxDecoration(color: const Color(0xFFFFF8E1), borderRadius: BorderRadius.circular(8)),
                            child: Text('Local Sandbox Email OTP: $_devOtpHint', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                          ),
                        ],
                        const SizedBox(height: 12),
                        TextField(
                          controller: _otpCtrl,
                          keyboardType: TextInputType.number,
                          maxLength: 6,
                          decoration: const InputDecoration(labelText: '6-Digit Email OTP *', counterText: ''),
                        ),
                        const SizedBox(height: 14),
                        ElevatedButton(
                          onPressed: _busy ? null : _verifyAndSubmit,
                          child: Text(_busy ? 'Verifying & Creating Account...' : 'Verify Email OTP & Sign Up →'),
                        ),
                        const SizedBox(height: 6),
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            TextButton(
                              onPressed: _busy ? null : () => setState(() => _step = 1),
                              child: const Text('← Edit Details'),
                            ),
                            TextButton(
                              onPressed: (_busy || _resendCooldown > 0) ? null : _sendOtp,
                              child: Text(_resendCooldown > 0 ? 'Resend in ${_resendCooldown}s' : 'Resend Email OTP'),
                            ),
                          ],
                        ),
                      ],
                    ),
            ),
          ),
        ],
      ),
    );
  }
}
