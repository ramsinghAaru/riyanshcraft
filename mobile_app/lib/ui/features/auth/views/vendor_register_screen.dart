import 'dart:io';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/app_state.dart';
import '../../../core/theme.dart';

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
  final _cityCtrl = TextEditingController();
  final _stateCtrl = TextEditingController();
  final _pinCtrl = TextEditingController();
  final _gstCtrl = TextEditingController();
  final _panCtrl = TextEditingController();
  final _pwdCtrl = TextEditingController();
  final _confirmCtrl = TextEditingController();

  String _businessType = 'Proprietorship';
  String _kycType = 'PAN Card';
  File? _kycFile;
  File? _logoFile;
  bool _acceptTerms = false;
  bool _busy = false;

  final _picker = ImagePicker();

  @override
  void dispose() {
    for (final c in [
      _nameCtrl,
      _atelierCtrl,
      _emailCtrl,
      _phoneCtrl,
      _dobCtrl,
      _addressCtrl,
      _cityCtrl,
      _stateCtrl,
      _pinCtrl,
      _gstCtrl,
      _panCtrl,
      _pwdCtrl,
      _confirmCtrl,
    ]) {
      c.dispose();
    }
    super.dispose();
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

  Future<void> _submit() async {
    if (!_acceptTerms) {
      showAppSnack(context, 'Accept Terms & DPDP Privacy Policy to submit.', isError: true);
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
        city: _cityCtrl.text,
        state: _stateCtrl.text,
        pincode: _pinCtrl.text,
        businessType: _businessType,
        acceptTerms: _acceptTerms,
        gstin: _gstCtrl.text,
        panNumber: _panCtrl.text,
        kycDocumentType: _kycType,
        businessLogo: _logoFile,
        kycDocument: _kycFile,
      );
      appState.setUser(user);
      if (mounted) {
        showAppSnack(context, 'Vendor application submitted! Awaiting Admin KYC review — no email OTP required.');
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
                    '2. Instant onboarding (no email OTP needed) — await Super Admin KYC approval.\n'
                    '3. Upload crafts up to ${p.maxVendorProductWeightKg.toStringAsFixed(0)} kg. Website Sale Price <= MRP; you view Selling Price & Bank Transfer Amount.\n'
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
              child: Column(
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
                  Row(
                    children: [
                      Expanded(child: TextField(controller: _cityCtrl, decoration: const InputDecoration(labelText: 'City *'))),
                      const SizedBox(width: 8),
                      Expanded(child: TextField(controller: _stateCtrl, decoration: const InputDecoration(labelText: 'State *'))),
                    ],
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
                    onPressed: _busy ? null : _submit,
                    style: ElevatedButton.styleFrom(backgroundColor: RiyanshTheme.terracotta),
                    child: Text(_busy ? 'Submitting Application...' : 'Submit Vendor Registration →'),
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
