import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/brand_app_bar.dart';
import '../view_models/cart_view_model.dart';

class CartCheckoutScreen extends StatefulWidget {
  const CartCheckoutScreen({super.key});

  @override
  State<CartCheckoutScreen> createState() => _CartCheckoutScreenState();
}

class _CartCheckoutScreenState extends State<CartCheckoutScreen> {
  CartViewModel? _vm;
  final _couponController = TextEditingController();

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final appState = AppScope.of(context);
    if (_vm == null) {
      _vm = CartViewModel(customerRepository: appState.customerRepo);
      if (appState.user != null) {
        _vm!.loadAll();
      }
    }
  }

  @override
  void dispose() {
    _couponController.dispose();
    _vm?.dispose();
    super.dispose();
  }

  Future<void> _showAddAddressDialog() async {
    final nameCtrl = TextEditingController();
    final phoneCtrl = TextEditingController();
    final lineCtrl = TextEditingController();
    final cityCtrl = TextEditingController();
    final stateCtrl = TextEditingController();
    final pinCtrl = TextEditingController();

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Add Delivery Address'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Recipient Name *')),
              const SizedBox(height: 8),
              TextField(controller: phoneCtrl, keyboardType: TextInputType.phone, decoration: const InputDecoration(labelText: '10-digit Mobile *')),
              const SizedBox(height: 8),
              TextField(controller: lineCtrl, decoration: const InputDecoration(labelText: 'Street / House No *')),
              const SizedBox(height: 8),
              TextField(controller: cityCtrl, decoration: const InputDecoration(labelText: 'City *')),
              const SizedBox(height: 8),
              TextField(controller: stateCtrl, decoration: const InputDecoration(labelText: 'State *')),
              const SizedBox(height: 8),
              TextField(controller: pinCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: '6-digit PIN Code *')),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Save Address')),
        ],
      ),
    );

    if (saved == true && mounted) {
      try {
        await _vm!.addAddress(
          recipientName: nameCtrl.text,
          phone: phoneCtrl.text,
          addressLine1: lineCtrl.text,
          city: cityCtrl.text,
          state: stateCtrl.text,
          pincode: pinCtrl.text,
        );
        if (mounted) showAppSnack(context, 'Delivery address saved.');
      } catch (e) {
        if (mounted) showAppSnack(context, e.toString(), isError: true);
      }
    }
  }

  Future<void> _placeOrder() async {
    final appState = AppScope.of(context);
    try {
      final result = await _vm!.placeOrder();
      await appState.refreshCart();
      final order = result['order'] as Map<String, dynamic>?;
      final orderNo = (order?['order_number'] ?? '').toString();
      if (mounted) {
        showAppSnack(context, 'Order $orderNo placed cleanly!');
        context.go('/account');
      }
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final appState = AppScope.of(context);
    final user = appState.user;

    if (user == null) {
      return Scaffold(
        appBar: const BrandAppBar(title: 'Shopping Bag', showBag: false),
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.shopping_bag_outlined, size: 52, color: RiyanshTheme.terracotta),
                const SizedBox(height: 12),
                const Text(
                  'Sign in to manage your bag & checkout',
                  style: TextStyle(fontSize: 17, fontWeight: FontWeight.w700),
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 6),
                const Text(
                  'Enjoy Free (₹0.00) checkout shipping, online prepaid discounts, and Store Wallet rewards.',
                  textAlign: TextAlign.center,
                  style: TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary),
                ),
                const SizedBox(height: 16),
                ElevatedButton(
                  onPressed: () => context.push('/login'),
                  child: const Text('Sign In to Continue'),
                ),
                const SizedBox(height: 8),
                TextButton(
                  onPressed: () => context.push('/register/customer'),
                  child: const Text('New Shopper? Create Customer Account'),
                ),
              ],
            ),
          ),
        ),
      );
    }

    final vm = _vm!;
    final cart = appState.cart;

    return Scaffold(
      appBar: const BrandAppBar(title: 'Bag & Express Checkout', showBag: false),
      body: AnimatedBuilder(
        animation: vm,
        builder: (context, _) {
          if (cart.items.isEmpty) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.shopping_bag_outlined, size: 52, color: RiyanshTheme.textMuted),
                    const SizedBox(height: 10),
                    const Text('Your Atelier Bag is Empty', style: TextStyle(fontSize: 17, fontWeight: FontWeight.w700)),
                    const SizedBox(height: 12),
                    ElevatedButton(
                      onPressed: () => context.go('/catalog'),
                      child: const Text('Explore Crafts'),
                    ),
                  ],
                ),
              ),
            );
          }

          final onlineSavings = vm.paymentMethod == 'razorpay'
              ? (cart.subtotal * (appState.platform.onlinePaymentDiscountPercent / 100))
              : 0.0;
          final netEstimate = (cart.subtotal - onlineSavings).clamp(0.0, double.infinity);

          return RefreshIndicator(
            onRefresh: () async {
              await appState.refreshCart();
              await vm.loadAll();
            },
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                ...cart.items.map((item) {
                  return Card(
                    margin: const EdgeInsets.only(bottom: 10),
                    child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Row(
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  item.product?.name ?? 'Craft Item',
                                  style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                                ),
                                if (item.variant != null)
                                  Text(item.variant!.name, style: const TextStyle(fontSize: 12, color: RiyanshTheme.terracotta)),
                                const SizedBox(height: 4),
                                Text(
                                  '${RiyanshTheme.formatInr(item.unitPrice)} × ${item.quantity} = ${RiyanshTheme.formatInr(item.lineTotal)}',
                                  style: const TextStyle(fontWeight: FontWeight.w600, color: RiyanshTheme.forestGreen),
                                ),
                              ],
                            ),
                          ),
                          IconButton(
                            icon: const Icon(Icons.remove_circle_outline),
                            onPressed: () async {
                              if (item.quantity <= 1) {
                                final updated = await appState.customerRepo.removeCartItem(item.id);
                                appState.setCart(updated);
                              } else {
                                final updated = await appState.customerRepo.updateCartItem(
                                  cartItemId: item.id,
                                  quantity: item.quantity - 1,
                                );
                                appState.setCart(updated);
                              }
                            },
                          ),
                          Text('${item.quantity}', style: const TextStyle(fontWeight: FontWeight.w700)),
                          IconButton(
                            icon: const Icon(Icons.add_circle_outline),
                            onPressed: () async {
                              try {
                                final updated = await appState.customerRepo.updateCartItem(
                                  cartItemId: item.id,
                                  quantity: item.quantity + 1,
                                );
                                appState.setCart(updated);
                              } catch (e) {
                                if (context.mounted) showAppSnack(context, e.toString(), isError: true);
                              }
                            },
                          ),
                        ],
                      ),
                    ),
                  );
                }),
                const SizedBox(height: 10),

                // Delivery Address Card
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            const Text('Delivery Address', style: TextStyle(fontWeight: FontWeight.w700)),
                            TextButton(
                              onPressed: _showAddAddressDialog,
                              child: const Text('+ Add Address'),
                            ),
                          ],
                        ),
                        if (vm.addresses.isEmpty)
                          const Text('No saved address yet. Tap "+ Add Address" above.', style: TextStyle(fontSize: 12))
                        else
                          ...vm.addresses.map((addr) {
                            return RadioListTile<int>(
                              contentPadding: EdgeInsets.zero,
                              dense: true,
                              value: addr.id,
                              groupValue: vm.selectedAddressId,
                              onChanged: (v) {
                                if (v != null) vm.setSelectedAddress(v);
                              },
                              title: Text('${addr.recipientName} • ${addr.pincode}'),
                              subtitle: Text('${addr.addressLine1}, ${addr.city}, ${addr.state}'),
                            );
                          }),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 10),

                // Payment Method (Neutral encrypted online gateway label + COD + Wallet)
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text('Payment Method', style: TextStyle(fontWeight: FontWeight.w700)),
                        RadioListTile<String>(
                          contentPadding: EdgeInsets.zero,
                          value: 'razorpay',
                          groupValue: vm.paymentMethod,
                          onChanged: (v) {
                            if (v != null) vm.setPaymentMethod(v);
                          },
                          title: const Text('Online Payment (UPI / Cards / NetBanking)'),
                          subtitle: Text(
                            'Save ${appState.platform.onlinePaymentDiscountPercent.toStringAsFixed(0)}% prepaid discount',
                            style: const TextStyle(color: RiyanshTheme.forestGreen, fontWeight: FontWeight.w600),
                          ),
                        ),
                        RadioListTile<String>(
                          contentPadding: EdgeInsets.zero,
                          value: 'cod',
                          groupValue: vm.paymentMethod,
                          onChanged: (v) {
                            if (v != null) vm.setPaymentMethod(v);
                          },
                          title: const Text('Cash on Delivery (COD)'),
                          subtitle: const Text('Pay upon doorstep parcel handover'),
                        ),
                        if (vm.wallet.walletBalance > 0)
                          CheckboxListTile(
                            contentPadding: EdgeInsets.zero,
                            value: vm.useWallet,
                            onChanged: (v) => vm.setUseWallet(v ?? false),
                            title: Text('Apply Store Wallet (${RiyanshTheme.formatInr(vm.wallet.walletBalance)})'),
                          ),
                        const SizedBox(height: 8),
                        TextField(
                          controller: _couponController,
                          onChanged: vm.setCouponCode,
                          decoration: const InputDecoration(
                            labelText: 'Promo Coupon Code (Optional, e.g. RIYANSH10)',
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 10),

                // Totals Card
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      children: [
                        _row('Subtotal', RiyanshTheme.formatInr(cart.subtotal)),
                        const SizedBox(height: 6),
                        _row(
                          'Shipping',
                          appState.platform.includeShippingInWebsitePrice ? 'Free (₹0.00)' : RiyanshTheme.formatInr(appState.platform.standardShippingFee),
                          valueColor: RiyanshTheme.forestGreen,
                        ),
                        if (onlineSavings > 0) ...[
                          const SizedBox(height: 6),
                          _row('Online Payment Savings', '-${RiyanshTheme.formatInr(onlineSavings)}', valueColor: RiyanshTheme.forestGreen),
                        ],
                        const Divider(height: 20),
                        _row('Estimated Total', RiyanshTheme.formatInr(netEstimate), bold: true),
                        const SizedBox(height: 14),
                        SizedBox(
                          width: double.infinity,
                          child: ElevatedButton(
                            onPressed: vm.checkingOut || vm.addresses.isEmpty ? null : _placeOrder,
                            child: Text(vm.checkingOut ? 'Confirming Order...' : 'Place Order →'),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  Widget _row(String label, String value, {bool bold = false, Color? valueColor}) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Text(
          label,
          style: TextStyle(
            fontWeight: bold ? FontWeight.w700 : FontWeight.w500,
            fontSize: bold ? 15 : 13,
          ),
        ),
        Text(
          value,
          style: TextStyle(
            fontWeight: bold ? FontWeight.w700 : FontWeight.w600,
            fontSize: bold ? 16 : 13,
            color: valueColor ?? RiyanshTheme.textPrimary,
          ),
        ),
      ],
    );
  }
}
