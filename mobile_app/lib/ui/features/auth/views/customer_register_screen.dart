import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/app_state.dart';
import '../../../core/theme.dart';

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
  final _cityCtrl = TextEditingController();
  final _stateCtrl = TextEditingController();
  final _refCtrl = TextEditingController();

  bool _acceptTerms = false;
  bool _busy = false;

  @override
  void dispose() {
    for (final c in [
      _nameCtrl,
      _emailCtrl,
      _phoneCtrl,
      _dobCtrl,
      _pwdCtrl,
      _confirmCtrl,
      _pinCtrl,
      _addressCtrl,
      _cityCtrl,
      _stateCtrl,
      _refCtrl,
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

  Future<void> _submit() async {
    if (!_acceptTerms) {
      showAppSnack(context, 'Accept Terms & DPDP Privacy Policy to continue.', isError: true);
      return;
    }
    final appState = AppScope.of(context);
    setState(() => _busy = true);
    try {
      final user = await appState.authRepo.registerCustomer(
        name: _nameCtrl.text,
        email: _emailCtrl.text,
        phone: _phoneCtrl.text,
        dateOfBirth: _dobCtrl.text,
        password: _pwdCtrl.text,
        passwordConfirmation: _confirmCtrl.text,
        acceptTerms: _acceptTerms,
        addressLine1: _addressCtrl.text,
        city: _cityCtrl.text,
        state: _stateCtrl.text,
        pincode: _pinCtrl.text,
        referralCode: _refCtrl.text,
      );
      appState.setUser(user);
      if (mounted) {
        showAppSnack(context, 'Customer account created! Welcome to RIYANSH LIVING.');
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
    final bonus = AppScope.of(context).platform.referralBonusAmount.toStringAsFixed(0);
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
                children: [
                  const Text('CUSTOMER REGISTRATION PROCESS', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: RiyanshTheme.terracotta)),
                  const SizedBox(height: 6),
                  Text('1. Enter 18+ details & mobile number.\n2. Add optional Referral Code for ₹$bonus Store Wallet credit.\n3. Enjoy Free ₹0 checkout shipping & 7-day replacements.', style: const TextStyle(fontSize: 12)),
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
                  TextField(controller: _addressCtrl, decoration: const InputDecoration(labelText: 'Address (Optional)')),
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      Expanded(child: TextField(controller: _cityCtrl, decoration: const InputDecoration(labelText: 'City'))),
                      const SizedBox(width: 8),
                      Expanded(child: TextField(controller: _pinCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'PIN Code'))),
                    ],
                  ),
                  const SizedBox(height: 10),
                  TextField(controller: _stateCtrl, decoration: const InputDecoration(labelText: 'State')),
                  const SizedBox(height: 10),
                  TextField(controller: _refCtrl, decoration: InputDecoration(labelText: 'Referral Code (Optional — ₹$bonus Bonus)')),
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
                        const Text('I am 18+ and agree to the ', style: TextStyle(fontSize: 12)),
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
                    child: Text(_busy ? 'Creating Account...' : 'Sign Up & Start Shopping →'),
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
