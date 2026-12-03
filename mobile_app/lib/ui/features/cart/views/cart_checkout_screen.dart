import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';

import '../../../../data/services/cashfree_checkout_service.dart';
import '../../../../domain/models/commerce_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/brand_app_bar.dart';
import '../../../core/widgets/status_chip.dart';
import '../../account/views/invoice_sheet.dart';
import '../view_models/cart_view_model.dart';

class CartCheckoutScreen extends StatefulWidget {
  const CartCheckoutScreen({super.key});

  @override
  State<CartCheckoutScreen> createState() => _CartCheckoutScreenState();
}

class _CartCheckoutScreenState extends State<CartCheckoutScreen> {
  CartViewModel? _vm;
  final _couponController = TextEditingController();
  Map<String, dynamic>? _placedOrder;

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
      var order = result['order'] as Map<String, dynamic>?;
      final cfOrder = result['cashfree_order'] as Map<String, dynamic>?;
      final cfEnv = (result['cashfree_env'] ?? cfOrder?['environment'] ?? 'sandbox').toString();
      final payMethod = (order?['payment_method'] ?? _vm!.paymentMethod).toString();
      final payStatus = (order?['payment_status'] ?? '').toString();

      if (payMethod == 'cashfree' && payStatus != 'paid' && cfOrder != null) {
        final sessionId = (cfOrder['payment_session_id'] ?? '').toString();
        final cfOrderId = (cfOrder['order_id'] ?? order?['cashfree_order_id'] ?? '').toString();
        final mode = (cfOrder['mode'] ?? '').toString();
        if (mode == 'test_keys_unset' || sessionId.isEmpty || cfOrderId.isEmpty) {
          await appState.refreshCart();
          throw Exception('Online payment gateway is currently unavailable on this environment. Please choose Cash on Delivery or contact support.');
        }

        final verifiedCfOrderId = await CashfreeCheckoutService().startWebCheckout(
          cashfreeOrderId: cfOrderId,
          paymentSessionId: sessionId,
          environment: cfEnv,
        );
        final orderId = (order?['id'] as num?)?.toInt();
        if (orderId != null) {
          final verified = await _vm!.verifyOrderPayment(
            orderId: orderId,
            cashfreeOrderId: verifiedCfOrderId.isNotEmpty ? verifiedCfOrderId : cfOrderId,
          );
          order = (verified['order'] as Map<String, dynamic>?) ?? order;
        }
      }

      await appState.refreshCart();
      final orderNo = (order?['order_number'] ?? '').toString();
      if (mounted) {
        setState(() {
          _placedOrder = order ?? {'order_number': orderNo, 'grand_total': 0};
        });
        showAppSnack(context, 'Order $orderNo confirmed cleanly!');
      }
    } catch (e) {
      await appState.refreshCart();
      if (mounted) showAppSnack(context, e.toString().replaceFirst('Exception: ', ''), isError: true);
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

    if (_placedOrder != null) {
      final ordNo = (_placedOrder!['order_number'] ?? 'RL-ORDER').toString();
      final totalVal = ((_placedOrder!['grand_total'] as num?) ?? 0).toDouble();
      final payMethod = (_placedOrder!['payment_method'] ?? 'cod').toString().toUpperCase();
      return Scaffold(
        appBar: const BrandAppBar(title: 'Order Confirmed', showBag: false),
        body: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Container(
              padding: const EdgeInsets.all(20),
              decoration: BoxDecoration(
                gradient: const LinearGradient(
                  colors: [RiyanshTheme.warmSurface, Colors.white],
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                ),
                borderRadius: BorderRadius.circular(20),
                border: Border.all(color: RiyanshTheme.linenBorder),
              ),
              child: Column(
                children: [
                  Container(
                    width: 60,
                    height: 60,
                    decoration: const BoxDecoration(
                      color: RiyanshTheme.forestGreen,
                      shape: BoxShape.circle,
                    ),
                    child: const Icon(Icons.verified_rounded, color: Colors.white, size: 30),
                  ),
                  const SizedBox(height: 12),
                  const Text(
                    'SANCTUARY EN ROUTE',
                    style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w700, letterSpacing: 1.1, color: RiyanshTheme.terracottaClay),
                  ),
                  const SizedBox(height: 6),
                  Text(
                    'Order Confirmed with Reverence',
                    textAlign: TextAlign.center,
                    style: RiyanshTheme.serifHeading(22),
                  ),
                  const SizedBox(height: 8),
                  const Text(
                    'Your order directly supports KYC-verified Indian artisans crafting solid Sheesham wood & natural macramé pieces.',
                    textAlign: TextAlign.center,
                    style: TextStyle(fontSize: 12.5, color: RiyanshTheme.textSecondary, height: 1.4),
                  ),
                  const SizedBox(height: 14),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: RiyanshTheme.linenBorder),
                    ),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Text('ORDER REFERENCE', style: TextStyle(fontSize: 10, fontWeight: FontWeight.w700, color: RiyanshTheme.textMuted)),
                              Text(ordNo, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                            ],
                          ),
                        ),
                        const SizedBox(width: 8),
                        OutlinedButton.icon(
                          onPressed: () {
                            Clipboard.setData(ClipboardData(text: ordNo));
                            showAppSnack(context, 'Order number copied.');
                          },
                          icon: const Icon(Icons.copy, size: 15),
                          label: const Text('Copy'),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Expanded(
                          child: Text(
                            'Workshop Dispatch Flow',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: RiyanshTheme.serifHeading(17),
                          ),
                        ),
                        const SizedBox(width: 8),
                        const StatusChip(label: 'Live'),
                      ],
                    ),
                    const SizedBox(height: 12),
                    _dispatchStage(Icons.check_circle, '1. Order Confirmed', 'Logged with the artisan workshop (${RiyanshTheme.formatInr(totalVal)} • $payMethod)', active: true),
                    _dispatchStage(Icons.inventory_2_outlined, '2. Studio Crafting & Wax Seal', 'Artisan verifies finish, packs safely, and marks Ready to Pick'),
                    _dispatchStage(Icons.local_shipping_outlined, '3. Insured India Courier Pickup', 'AWB telemetry unlocks live tracking inside Track & Orders'),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 16),
            ElevatedButton.icon(
              onPressed: () {
                setState(() => _placedOrder = null);
                context.go('/track-order');
              },
              icon: const Icon(Icons.local_shipping_outlined),
              label: const Text('Track Workshop Dispatch'),
            ),
            if (((_placedOrder!['invoices'] as List<dynamic>?) ?? const []).isNotEmpty) ...[
              const SizedBox(height: 10),
              OutlinedButton.icon(
                onPressed: () {
                  final parsedOrder = CustomerOrder.fromJson(_placedOrder!);
                  if (parsedOrder.invoices.isNotEmpty) {
                    showOrderInvoiceSheet(
                      context,
                      order: parsedOrder,
                      invoice: parsedOrder.invoices.first,
                    );
                  }
                },
                icon: const Icon(Icons.receipt_long_rounded),
                label: const Text('View GST Tax Invoice'),
              ),
            ],
            const SizedBox(height: 10),
            OutlinedButton.icon(
              onPressed: () {
                setState(() => _placedOrder = null);
                context.go('/account');
              },
              icon: const Icon(Icons.replay_rounded),
              label: const Text('View Order History & Buy Again'),
            ),
            const SizedBox(height: 6),
            TextButton(
              onPressed: () {
                setState(() => _placedOrder = null);
                context.go('/');
              },
              child: const Text('Continue Shopping Crafts'),
            ),
          ],
        ),
      );
    }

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

          final onlineSavings = vm.paymentMethod == 'cashfree'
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
                Container(
                  margin: const EdgeInsets.only(bottom: 12),
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                  decoration: BoxDecoration(
                    color: RiyanshTheme.warmSurface,
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: RiyanshTheme.linenBorder),
                  ),
                  child: const Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Expanded(
                        child: Text(
                          '100% HANDCRAFTED GUARANTEE',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(fontSize: 10.5, fontWeight: FontWeight.w700, color: RiyanshTheme.woodDark),
                        ),
                      ),
                      SizedBox(width: 8),
                      Text(
                        'Direct from Artisans',
                        style: TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: RiyanshTheme.forestAccent),
                      ),
                    ],
                  ),
                ),
                ...cart.items.map((item) {
                  final prod = item.product;
                  final imgUrl = prod?.primaryImageUrl ?? '';
                  return Card(
                    margin: const EdgeInsets.only(bottom: 10),
                    child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Row(
                        children: [
                          InkWell(
                            onTap: prod?.slug != null && prod!.slug.isNotEmpty
                                ? () => context.push('/products/${prod.slug}')
                                : null,
                            child: ClipRRect(
                              borderRadius: BorderRadius.circular(10),
                              child: Container(
                                width: 64,
                                height: 64,
                                decoration: BoxDecoration(
                                  color: RiyanshTheme.warmSurface,
                                  border: Border.all(color: RiyanshTheme.linenBorder),
                                ),
                                child: imgUrl.isNotEmpty
                                    ? Image.network(
                                        imgUrl,
                                        fit: BoxFit.cover,
                                        errorBuilder: (_, __, ___) => Image.asset('assets/images/riyansh-logo.png', fit: BoxFit.contain),
                                      )
                                    : Image.asset('assets/images/riyansh-logo.png', fit: BoxFit.contain),
                              ),
                            ),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                if (prod?.shop?.name != null)
                                  Text(
                                    'ATELIER: ${prod!.shop!.name.toUpperCase()}',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(fontSize: 9.5, fontWeight: FontWeight.w700, color: RiyanshTheme.terracotta),
                                  ),
                                InkWell(
                                  onTap: prod?.slug != null && prod!.slug.isNotEmpty
                                      ? () => context.push('/products/${prod.slug}')
                                      : null,
                                  child: Text(
                                    prod?.name ?? 'Craft Item',
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                    style: RiyanshTheme.serifHeading(14.5),
                                  ),
                                ),
                                if (item.variant != null)
                                  Text(
                                    'Finish: ${item.variant!.name}',
                                    style: const TextStyle(fontSize: 11.5, color: RiyanshTheme.textSecondary),
                                  ),
                                const SizedBox(height: 4),
                                Text(
                                  '${RiyanshTheme.formatInr(item.unitPrice)} × ${item.quantity} = ${RiyanshTheme.formatInr(item.lineTotal)}',
                                  style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: RiyanshTheme.forestGreen),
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
                            const Expanded(child: Text('Delivery Address', style: TextStyle(fontWeight: FontWeight.w700))),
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
                          value: 'cashfree',
                          groupValue: vm.paymentMethod,
                          onChanged: (v) {
                            if (v != null) vm.setPaymentMethod(v);
                          },
                          title: const Text('Cashfree Online Payment (UPI / Cards / NetBanking)'),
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
        Expanded(
          child: Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              fontWeight: bold ? FontWeight.w700 : FontWeight.w500,
              fontSize: bold ? 15 : 13,
            ),
          ),
        ),
        const SizedBox(width: 8),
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

  Widget _dispatchStage(IconData icon, String title, String subtitle, {bool active = false}) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 19, color: active ? RiyanshTheme.forestGreen : RiyanshTheme.textMuted),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  style: TextStyle(
                    fontSize: 13,
                    fontWeight: FontWeight.w700,
                    color: active ? RiyanshTheme.forestGreen : RiyanshTheme.textPrimary,
                  ),
                ),
                Text(subtitle, style: const TextStyle(fontSize: 11.5, color: RiyanshTheme.textSecondary)),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
