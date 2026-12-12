import 'dart:async';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/india_state_city_fields.dart';

class VendorRegisterScreen extends StatefulWidget {
  const VendorRegisterScreen({super.key});

  @override
  State<VendorRegisterScreen> createState() => _VendorRegisterScreenState();
}

class _VendorRegisterScreenState extends State<VendorRegisterScreen> {
  final _nameCtrl = TextEditingController();
  final _atelierCtrl = TextEditingController();
  final _emailCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _dobCtrl = TextEditingController();
  final _addressCtrl = TextEditingController();
  String _cityValue = '';
  String _stateValue = '';
  final _pinCtrl = TextEditingController();
  final _gstCtrl = TextEditingController();
  final _panCtrl = TextEditingController();
  final _pwdCtrl = TextEditingController();
  final _confirmCtrl = TextEditingController();
  final _otpCtrl = TextEditingController();

  String _businessType = 'Proprietorship';
  String _kycType = 'PAN Card';
  File? _kycFile;
  File? _logoFile;
  bool _acceptTerms = false;
  int _step = 1;
  int _resendCooldown = 0;
  String? _devOtpHint;
  bool _busy = false;
  Timer? _timer;

  final _picker = ImagePicker();

  @override
  void dispose() {
    _timer?.cancel();
    for (final c in [
      _nameCtrl,
      _atelierCtrl,
      _emailCtrl,
      _phoneCtrl,
      _dobCtrl,
      _addressCtrl,
      _pinCtrl,
      _gstCtrl,
      _panCtrl,
      _pwdCtrl,
      _confirmCtrl,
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
      initialDate: DateTime(now.year - 28, 1, 1),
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

  Future<void> _pickImage(bool isKyc) async {
    final picked = await _picker.pickImage(source: ImageSource.gallery, imageQuality: 85);
    if (picked != null) {
      setState(() {
        if (isKyc) {
          _kycFile = File(picked.path);
        } else {
          _logoFile = File(picked.path);
        }
      });
    }
  }

  bool _validateStep1() {
    if (_nameCtrl.text.trim().length < 2 || _atelierCtrl.text.trim().length < 2) {
      showAppSnack(context, 'Full name and Business / Atelier name are required.', isError: true);
      return false;
    }
    if (!_emailCtrl.text.contains('@')) {
      showAppSnack(context, 'Enter a valid business email address.', isError: true);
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
    if (_addressCtrl.text.trim().isEmpty || _stateValue.trim().isEmpty || _cityValue.trim().isEmpty) {
      showAppSnack(context, 'Workshop address, State and City are required.', isError: true);
      return false;
    }
    if (!RegExp(r'^[1-9]\d{5}$').hasMatch(_pinCtrl.text.trim())) {
      showAppSnack(context, 'Enter a valid 6-digit PIN code.', isError: true);
      return false;
    }
    if (_pwdCtrl.text.length < 8 || _pwdCtrl.text != _confirmCtrl.text) {
      showAppSnack(context, 'Password must be 8+ chars and match Confirm Password.', isError: true);
      return false;
    }
    if (!_acceptTerms) {
      showAppSnack(context, 'Accept Terms & DPDP Privacy Policy to continue.', isError: true);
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
        purpose: 'vendor_signup',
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
      showAppSnack(context, 'Enter the 6-digit Business Email OTP.', isError: true);
      return;
    }
    final appState = AppScope.of(context);
    setState(() => _busy = true);
    try {
      final user = await appState.authRepo.registerVendor(
        fullName: _nameCtrl.text,
        businessName: _atelierCtrl.text,
        email: _emailCtrl.text,
        mobileNumber: _phoneCtrl.text,
        dateOfBirth: _dobCtrl.text,
        password: _pwdCtrl.text,
        passwordConfirmation: _confirmCtrl.text,
        businessAddress: _addressCtrl.text,
        city: _cityValue,
        state: _stateValue,
        pincode: _pinCtrl.text,
        businessType: _businessType,
        acceptTerms: _acceptTerms,
        emailOtp: _otpCtrl.text.trim(),
        gstin: _gstCtrl.text,
        panNumber: _panCtrl.text,
        kycDocumentType: _kycType,
        businessLogo: _logoFile,
        kycDocument: _kycFile,
      );
      appState.setUser(user);
      if (mounted) {
        showAppSnack(context, 'Email verified & vendor application submitted for Super Admin KYC review.');
        context.go('/vendor-studio');
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final p = AppScope.of(context).platform;
    return Scaffold(
      appBar: AppBar(title: const Text('Vendor Atelier Registration')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            color: RiyanshTheme.warmSurface,
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text(
                    'VENDOR REGISTRATION & PAYOUT PROCESS',
                    style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: RiyanshTheme.terracotta),
                  ),
                  const SizedBox(height: 6),
                  Text(
                    '1. Submit 18+ studio details & KYC proof (₹0 monthly subscription).\n'
                    '2. Verify Business Email via 6-digit Email OTP & await Super Admin KYC approval.\n'
                    '3. Upload crafts up to ${p.maxVendorProductWeightKg.toStringAsFixed(0)} kg. Sale Price <= MRP; commission & shipping are deducted for Bank Transfer Amount.\n'
                    '4. Post-dispatch customer returns deduct fixed ₹${p.returnFixedPayoutDeduction.toStringAsFixed(0)}.',
                    style: const TextStyle(fontSize: 12),
                  ),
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
                        TextField(controller: _nameCtrl, decoration: const InputDecoration(labelText: 'Full Owner Name *')),
                        const SizedBox(height: 10),
                        TextField(controller: _atelierCtrl, decoration: const InputDecoration(labelText: 'Business / Atelier Name *')),
                        const SizedBox(height: 10),
                        TextField(controller: _emailCtrl, keyboardType: TextInputType.emailAddress, decoration: const InputDecoration(labelText: 'Business Email *')),
                        const SizedBox(height: 10),
                        TextField(controller: _phoneCtrl, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: '10-digit Mobile *')),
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
                        DropdownButtonFormField<String>(
                          value: _businessType,
                          decoration: const InputDecoration(labelText: 'Business Type *'),
                          items: const [
                            DropdownMenuItem(value: 'Individual Artisan', child: Text('Individual Artisan')),
                            DropdownMenuItem(value: 'Proprietorship', child: Text('Proprietorship')),
                            DropdownMenuItem(value: 'Partnership', child: Text('Partnership')),
                            DropdownMenuItem(value: 'Private Limited', child: Text('Private Limited / LLP')),
                          ],
                          onChanged: (v) {
                            if (v != null) setState(() => _businessType = v);
                          },
                        ),
                        const SizedBox(height: 10),
                        TextField(controller: _addressCtrl, decoration: const InputDecoration(labelText: 'Workshop Address *')),
                        const SizedBox(height: 10),
                        IndiaStateCityFields(
                          requiredFields: true,
                          stateValue: _stateValue,
                          cityValue: _cityValue,
                          onStateChanged: (st) => setState(() => _stateValue = st),
                          onCityChanged: (c) => setState(() => _cityValue = c),
                        ),
                        const SizedBox(height: 10),
                        TextField(controller: _pinCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: '6-digit Workshop PIN Code *')),
                        const SizedBox(height: 10),
                        Row(
                          children: [
                            Expanded(child: TextField(controller: _gstCtrl, decoration: const InputDecoration(labelText: 'GSTIN (Optional)'))),
                            const SizedBox(width: 8),
                            Expanded(child: TextField(controller: _panCtrl, decoration: const InputDecoration(labelText: 'PAN Number (Optional)'))),
                          ],
                        ),
                        const SizedBox(height: 10),
                        DropdownButtonFormField<String>(
                          value: _kycType,
                          decoration: const InputDecoration(labelText: 'KYC Document Type'),
                          items: const [
                            DropdownMenuItem(value: 'PAN Card', child: Text('PAN Card')),
                            DropdownMenuItem(value: 'Aadhaar Card', child: Text('Aadhaar Card')),
                            DropdownMenuItem(value: 'GST Certificate', child: Text('GST Certificate')),
                          ],
                          onChanged: (v) {
                            if (v != null) setState(() => _kycType = v);
                          },
                        ),
                        const SizedBox(height: 10),
                        Row(
                          children: [
                            Expanded(
                              child: OutlinedButton.icon(
                                onPressed: () => _pickImage(true),
                                icon: const Icon(Icons.upload_file),
                                label: Text(_kycFile == null ? 'Upload KYC Photo' : 'KYC Attached'),
                              ),
                            ),
                            const SizedBox(width: 8),
                            Expanded(
                              child: OutlinedButton.icon(
                                onPressed: () => _pickImage(false),
                                icon: const Icon(Icons.image_outlined),
                                label: Text(_logoFile == null ? 'Studio Logo' : 'Logo Attached'),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 10),
                        TextField(controller: _pwdCtrl, obscureText: true, decoration: const InputDecoration(labelText: 'Password (min 8 chars) *')),
                        const SizedBox(height: 10),
                        TextField(controller: _confirmCtrl, obscureText: true, decoration: const InputDecoration(labelText: 'Confirm Password *')),
                        const SizedBox(height: 8),
                        CheckboxListTile(
                          contentPadding: EdgeInsets.zero,
                          value: _acceptTerms,
                          onChanged: (v) => setState(() => _acceptTerms = v ?? false),
                          title: Wrap(
                            children: [
                              const Text('I confirm 18+ age and agree to ', style: TextStyle(fontSize: 12)),
                              InkWell(
                                onTap: () => context.push('/pages/privacy-policy'),
                                child: const Text('DPDP Privacy Policy', style: TextStyle(fontSize: 12, decoration: TextDecoration.underline, fontWeight: FontWeight.w600)),
                              ),
                              const Text(' & ', style: TextStyle(fontSize: 12)),
                              InkWell(
                                onTap: () => context.push('/pages/grievance-compliance'),
                                child: const Text('Marketplace Guidelines', style: TextStyle(fontSize: 12, decoration: TextDecoration.underline, fontWeight: FontWeight.w600)),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: 10),
                        ElevatedButton(
                          onPressed: _busy ? null : _sendOtp,
                          style: ElevatedButton.styleFrom(backgroundColor: RiyanshTheme.terracotta),
                          child: Text(_busy ? 'Sending Email OTP...' : 'Continue & Verify Business Email →'),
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
                          decoration: const InputDecoration(labelText: '6-Digit Business Email OTP *', counterText: ''),
                        ),
                        const SizedBox(height: 14),
                        ElevatedButton(
                          onPressed: _busy ? null : _verifyAndSubmit,
                          style: ElevatedButton.styleFrom(backgroundColor: RiyanshTheme.terracotta),
                          child: Text(_busy ? 'Verifying & Submitting...' : 'Verify Email OTP & Submit →'),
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
