import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../app_state.dart';
import '../theme.dart';
import 'india_state_city_fields.dart';

Future<void> showEditProfileDialog(BuildContext context) async {
  final appState = AppScope.of(context);
  final user = appState.user;
  if (user == null) return;

  final nameCtrl = TextEditingController(text: user.name);
  final phoneCtrl = TextEditingController(text: user.phone);
  String cityValue = user.city ?? '';
  String stateValue = user.state ?? '';
  final pinCtrl = TextEditingController(text: user.pincode ?? '');
  bool busy = false;

  await showDialog<void>(
    context: context,
    builder: (ctx) => StatefulBuilder(
      builder: (ctx, setModalState) => AlertDialog(
        title: Text('Edit Profile', style: RiyanshTheme.serifHeading(18)),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Full Name *')),
              const SizedBox(height: 10),
              TextField(
                controller: phoneCtrl,
                keyboardType: TextInputType.phone,
                decoration: const InputDecoration(labelText: 'Mobile Number *'),
              ),
              const SizedBox(height: 10),
              IndiaStateCityFields(
                stateValue: stateValue,
                cityValue: cityValue,
                onStateChanged: (st) => setModalState(() => stateValue = st),
                onCityChanged: (c) => setModalState(() => cityValue = c),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: pinCtrl,
                keyboardType: TextInputType.number,
                decoration: const InputDecoration(labelText: 'PIN Code'),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: busy ? null : () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: busy
                ? null
                : () async {
                    if (nameCtrl.text.trim().isEmpty || phoneCtrl.text.trim().isEmpty) {
                      showAppSnack(context, 'Name and phone are required.', isError: true);
                      return;
                    }
                    setModalState(() => busy = true);
                    try {
                      await appState.updateProfile(
                        name: nameCtrl.text,
                        phone: phoneCtrl.text,
                        city: cityValue,
                        state: stateValue,
                        pincode: pinCtrl.text,
                      );
                      if (ctx.mounted) Navigator.pop(ctx);
                      if (context.mounted) showAppSnack(context, 'Profile updated cleanly.');
                    } catch (e) {
                      setModalState(() => busy = false);
                      if (context.mounted) showAppSnack(context, e.toString(), isError: true);
                    }
                  },
            child: Text(busy ? 'Saving...' : 'Save Profile'),
          ),
        ],
      ),
    ),
  );
}

Future<void> showChangePasswordDialog(BuildContext context) async {
  final appState = AppScope.of(context);
  final currentCtrl = TextEditingController();
  final newCtrl = TextEditingController();
  final confirmCtrl = TextEditingController();
  bool busy = false;

  await showDialog<void>(
    context: context,
    builder: (ctx) => StatefulBuilder(
      builder: (ctx, setModalState) => AlertDialog(
        title: Text('Change Password', style: RiyanshTheme.serifHeading(18)),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: currentCtrl,
                obscureText: true,
                decoration: const InputDecoration(labelText: 'Current Password *'),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: newCtrl,
                obscureText: true,
                decoration: const InputDecoration(labelText: 'New Password (8+ chars) *'),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: confirmCtrl,
                obscureText: true,
                decoration: const InputDecoration(labelText: 'Confirm New Password *'),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: busy ? null : () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: busy
                ? null
                : () async {
                    if (newCtrl.text.length < 8) {
                      showAppSnack(context, 'New password must be at least 8 characters.', isError: true);
                      return;
                    }
                    if (newCtrl.text != confirmCtrl.text) {
                      showAppSnack(context, 'Password confirmation does not match.', isError: true);
                      return;
                    }
                    setModalState(() => busy = true);
                    try {
                      final msg = await appState.changePassword(
                        currentPassword: currentCtrl.text,
                        password: newCtrl.text,
                        passwordConfirmation: confirmCtrl.text,
                      );
                      if (ctx.mounted) Navigator.pop(ctx);
                      if (context.mounted) showAppSnack(context, msg);
                    } catch (e) {
                      setModalState(() => busy = false);
                      if (context.mounted) showAppSnack(context, e.toString(), isError: true);
                    }
                  },
            child: Text(busy ? 'Updating...' : 'Update Password'),
          ),
        ],
      ),
    ),
  );
}

Future<void> showDeleteAccountDialog(BuildContext context) async {
  final appState = AppScope.of(context);
  final user = appState.user;
  if (user == null) return;

  final pwdCtrl = TextEditingController();
  final reasonCtrl = TextEditingController();
  bool busy = false;

  await showDialog<void>(
    context: context,
    builder: (ctx) => StatefulBuilder(
      builder: (ctx, setModalState) => AlertDialog(
        title: Text(
          'Delete Account & Profile',
          style: RiyanshTheme.serifHeading(18).copyWith(color: RiyanshTheme.danger),
        ),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                user.isVendor
                    ? 'Permanently delete your Vendor profile, deactivate your shop, and delist your catalog items. Enter your current password to confirm.'
                    : 'Permanently delete your account & profile across all devices. Enter your current password to confirm.',
                style: const TextStyle(fontSize: 12.5, color: RiyanshTheme.textSecondary),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: pwdCtrl,
                obscureText: true,
                decoration: const InputDecoration(labelText: 'Confirm Current Password *'),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: reasonCtrl,
                decoration: const InputDecoration(labelText: 'Reason (optional)'),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: busy ? null : () => Navigator.pop(ctx), child: const Text('Cancel')),
          ElevatedButton(
            style: ElevatedButton.styleFrom(backgroundColor: RiyanshTheme.danger),
            onPressed: busy
                ? null
                : () async {
                    if (pwdCtrl.text.isEmpty) {
                      showAppSnack(context, 'Enter current password to confirm deletion.', isError: true);
                      return;
                    }
                    setModalState(() => busy = true);
                    try {
                      final msg = await appState.deleteAccount(
                        currentPassword: pwdCtrl.text,
                        reason: reasonCtrl.text,
                      );
                      if (ctx.mounted) Navigator.pop(ctx);
                      if (context.mounted) {
                        showAppSnack(context, msg);
                        context.go('/account');
                      }
                    } catch (e) {
                      setModalState(() => busy = false);
                      if (context.mounted) showAppSnack(context, e.toString(), isError: true);
                    }
                  },
            child: Text(busy ? 'Deleting...' : 'Confirm Delete'),
          ),
        ],
      ),
    ),
  );
}
