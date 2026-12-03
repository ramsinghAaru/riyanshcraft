import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../../../domain/models/commerce_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';

Future<void> showOrderInvoiceSheet(
  BuildContext context, {
  required CustomerOrder order,
  required OrderInvoice invoice,
}) {
  final summaryText = [
    'RIYANSH LIVING — TAX INVOICE',
    'Invoice #: ${invoice.invoiceNumber}',
    'Order #: ${order.orderNumber}',
    'Issued By: ${invoice.issuerName}',
    if (invoice.issuerAddress.isNotEmpty) invoice.issuerAddress,
    'Billed To: ${invoice.billingName}',
    if (invoice.billingAddress.isNotEmpty) invoice.billingAddress,
    '',
    'ITEMS:',
    ...invoice.lineItems.map(
      (li) =>
          '- ${li.description} x ${li.quantity} (HSN ${li.hsnCode}) = ${RiyanshTheme.formatInr(li.total)}',
    ),
    '',
    'Subtotal: ${RiyanshTheme.formatInr(invoice.subtotal)}',
    if (invoice.taxAmount > 0) 'Included GST: ${RiyanshTheme.formatInr(invoice.taxAmount)}',
    if (invoice.discountAmount > 0) 'Discount: -${RiyanshTheme.formatInr(invoice.discountAmount)}',
    if (order.walletAmountUsed > 0) 'Wallet Used: -${RiyanshTheme.formatInr(order.walletAmountUsed)}',
    'Shipping: ${order.shippingTotal <= 0 ? 'Free (₹0)' : RiyanshTheme.formatInr(order.shippingTotal)}',
    'Grand Total: ${RiyanshTheme.formatInr(invoice.totalAmount)}',
  ].join('\n');

  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.white,
    shape: const RoundedRectangleBorder(
      borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
    ),
    builder: (ctx) => SafeArea(
      child: DraggableScrollableSheet(
        initialChildSize: 0.78,
        maxChildSize: 0.94,
        minChildSize: 0.45,
        expand: false,
        builder: (ctx, scrollCtrl) => ListView(
          controller: scrollCtrl,
          padding: const EdgeInsets.all(20),
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'TAX INVOICE',
                        style: TextStyle(
                          fontSize: 10.5,
                          fontWeight: FontWeight.w700,
                          letterSpacing: 1.2,
                          color: RiyanshTheme.terracotta,
                        ),
                      ),
                      Text(invoice.invoiceNumber, style: RiyanshTheme.serifHeading(20)),
                      Text(
                        'Order ${order.orderNumber} • ${order.paymentMethod.toUpperCase()} (${order.paymentStatus.toUpperCase()})',
                        style: const TextStyle(fontSize: 11.5, color: RiyanshTheme.textSecondary),
                      ),
                    ],
                  ),
                ),
                IconButton(
                  onPressed: () => Navigator.of(ctx).pop(),
                  icon: const Icon(Icons.close),
                ),
              ],
            ),
            const SizedBox(height: 12),
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: RiyanshTheme.warmSurface,
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: RiyanshTheme.linenBorder),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Issued By', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: RiyanshTheme.forestGreen)),
                  Text(invoice.issuerName, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                  if (invoice.issuerAddress.isNotEmpty)
                    Text(invoice.issuerAddress, style: const TextStyle(fontSize: 11.5, color: RiyanshTheme.textSecondary)),
                  const SizedBox(height: 10),
                  const Text('Billed To', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: RiyanshTheme.forestGreen)),
                  Text(invoice.billingName, style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600)),
                  if (invoice.billingAddress.isNotEmpty)
                    Text(invoice.billingAddress, style: const TextStyle(fontSize: 11.5, color: RiyanshTheme.textSecondary)),
                ],
              ),
            ),
            const SizedBox(height: 12),
            Container(
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: RiyanshTheme.linenBorder),
              ),
              child: Column(
                children: [
                  for (var i = 0; i < invoice.lineItems.length; i++) ...[
                    if (i > 0) const Divider(height: 1, color: RiyanshTheme.linenBorder),
                    Padding(
                      padding: const EdgeInsets.all(12),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  '${invoice.lineItems[i].description} × ${invoice.lineItems[i].quantity}',
                                  style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
                                ),
                                const SizedBox(height: 2),
                                Text(
                                  [
                                    'HSN ${invoice.lineItems[i].hsnCode}',
                                    if (invoice.lineItems[i].vendorGstin.isNotEmpty &&
                                        invoice.lineItems[i].vendorGstin != 'UNREGISTERED')
                                      'Seller GSTIN: ${invoice.lineItems[i].vendorGstin}',
                                    if (invoice.lineItems[i].taxableValue > 0)
                                      'Taxable ${RiyanshTheme.formatInr(invoice.lineItems[i].taxableValue)} + GST (${invoice.lineItems[i].gstPercent.toStringAsFixed(0)}%) ${RiyanshTheme.formatInr(invoice.lineItems[i].gstAmount)}',
                                  ].join(' • '),
                                  style: const TextStyle(fontSize: 10.5, color: RiyanshTheme.textSecondary),
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(width: 8),
                          Text(
                            RiyanshTheme.formatInr(invoice.lineItems[i].total),
                            style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700),
                          ),
                        ],
                      ),
                    ),
                  ],
                ],
              ),
            ),
            const SizedBox(height: 14),
            _invRow('Subtotal', RiyanshTheme.formatInr(invoice.subtotal)),
            if (invoice.taxAmount > 0)
              _invRow('Included Tax (GST)', RiyanshTheme.formatInr(invoice.taxAmount)),
            if (invoice.discountAmount > 0)
              _invRow(
                'Total Discount',
                '-${RiyanshTheme.formatInr(invoice.discountAmount)}',
                valueColor: RiyanshTheme.forestGreen,
              ),
            if (order.walletAmountUsed > 0)
              _invRow(
                'Wallet Credit Used',
                '-${RiyanshTheme.formatInr(order.walletAmountUsed)}',
                valueColor: RiyanshTheme.forestGreen,
              ),
            _invRow(
              'Shipping',
              order.shippingTotal <= 0 ? 'Free (₹0.00)' : RiyanshTheme.formatInr(order.shippingTotal),
            ),
            const Divider(height: 18),
            _invRow('Grand Total', RiyanshTheme.formatInr(invoice.totalAmount), bold: true),
            const SizedBox(height: 16),
            Row(
              children: [
                Expanded(
                  child: ElevatedButton.icon(
                    onPressed: () {
                      Clipboard.setData(ClipboardData(text: summaryText));
                      Navigator.of(ctx).pop();
                      showAppSnack(context, 'Tax Invoice ${invoice.invoiceNumber} copied.');
                    },
                    icon: const Icon(Icons.copy, size: 16),
                    label: const Text('Copy Tax Invoice'),
                  ),
                ),
                const SizedBox(width: 10),
                OutlinedButton(
                  onPressed: () => Navigator.of(ctx).pop(),
                  child: const Text('Close'),
                ),
              ],
            ),
          ],
        ),
      ),
    ),
  );
}

Widget _invRow(String label, String value, {bool bold = false, Color? valueColor}) {
  return Padding(
    padding: const EdgeInsets.symmetric(vertical: 2),
    child: Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Text(label, style: TextStyle(fontSize: bold ? 14.5 : 12.5, fontWeight: bold ? FontWeight.w700 : FontWeight.w500)),
        Text(
          value,
          style: TextStyle(
            fontSize: bold ? 15.5 : 12.5,
            fontWeight: bold ? FontWeight.w700 : FontWeight.w600,
            color: valueColor ?? (bold ? RiyanshTheme.forestGreen : RiyanshTheme.textPrimary),
          ),
        ),
      ],
    ),
  );
}
