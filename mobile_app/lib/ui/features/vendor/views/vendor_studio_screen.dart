import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../../../../domain/models/vendor_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/status_chip.dart';
import '../../../core/widgets/theme_png_icon.dart';
import '../view_models/vendor_view_model.dart';

class VendorStudioScreen extends StatefulWidget {
  const VendorStudioScreen({super.key});

  @override
  State<VendorStudioScreen> createState() => _VendorStudioScreenState();
}

class _VendorStudioScreenState extends State<VendorStudioScreen> {
  VendorViewModel? _vm;
  int _activeTab = 0; // 0 = Orders, 1 = Craft Catalog
  String _orderStageFilter = 'all';

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_vm == null) {
      final appState = AppScope.of(context);
      final isApproved = appState.user?.vendorProfile?.isApproved ?? false;
      _vm = VendorViewModel(vendorRepository: appState.vendorRepo)
        ..loadAll(isApproved: isApproved);
    }
  }

  @override
  void dispose() {
    _vm?.dispose();
    super.dispose();
  }

  Future<void> _showAddProductDialog() async {
    final appState = AppScope.of(context);
    final vm = _vm!;
    final catSearchCtrl = TextEditingController();
    final imageUrlCtrl = TextEditingController();
    final skuCtrl = TextEditingController();
    final nameCtrl = TextEditingController();
    final mrpCtrl = TextEditingController(text: '999');
    final saleCtrl = TextEditingController(text: '500');
    final stockCtrl = TextEditingController(text: '10');
    final weightCtrl = TextEditingController(text: '500');
    final descCtrl = TextEditingController();
    int? catId = vm.categories.isNotEmpty ? vm.categories.first.id : null;
    int step = 0; // 0 = Category + Front Images, 1 = Full Product Form
    int imageTab = 0; // 0 = File Picker, 1 = Image URLs
    bool staging = false;
    final pickedPaths = <String>[];
    final imageUrls = <String>[];

    await showDialog<void>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) {
          final filteredCategories = catSearchCtrl.text.trim().isEmpty
              ? vm.categories
              : vm.categories
                  .where((c) => c.name.toLowerCase().contains(catSearchCtrl.text.trim().toLowerCase()))
                  .toList();
          final dropdownCategories = filteredCategories.isNotEmpty ? filteredCategories : vm.categories;
          if (catId == null || !dropdownCategories.any((c) => c.id == catId)) {
            if (dropdownCategories.isNotEmpty) catId = dropdownCategories.first.id;
          }

          final mrp = double.tryParse(mrpCtrl.text) ?? 0.0;
          final sale = double.tryParse(saleCtrl.text);
          final weightG = double.tryParse(weightCtrl.text) ?? 0.0;
          final preview = VendorPricingPreview.calculate(
            regularMrp: mrp,
            salePrice: sale,
            platform: appState.platform,
          );
          final weightValid = VendorPricingPreview.isWeightWithinLimit(
            weightGrams: weightG,
            maxWeightKg: appState.platform.maxVendorProductWeightKg,
          );

          Future<void> handleProceedToForm() async {
            final draftUrl = imageUrlCtrl.text.trim();
            if (draftUrl.isNotEmpty &&
                (draftUrl.startsWith('http://') || draftUrl.startsWith('https://') || draftUrl.startsWith('/storage/'))) {
              if (!imageUrls.contains(draftUrl)) {
                imageUrls.add(draftUrl);
              }
              imageUrlCtrl.clear();
            }
            if (pickedPaths.isNotEmpty) {
              setModalState(() => staging = true);
              try {
                final staged = await appState.vendorRepo.stageProductImages(pickedPaths);
                for (final u in staged) {
                  if (!imageUrls.contains(u)) imageUrls.add(u);
                }
                pickedPaths.clear();
              } catch (e) {
                if (mounted) showAppSnack(context, e.toString(), isError: true);
              } finally {
                if (ctx.mounted) setModalState(() => staging = false);
              }
            }
            if (ctx.mounted) {
              setModalState(() => step = 1);
            }
          }

          if (step == 0) {
            return AlertDialog(
              title: const Text('Add Craft Product • Front Photo'),
              content: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (vm.categories.isNotEmpty) ...[
                      TextField(
                        controller: catSearchCtrl,
                        onChanged: (_) => setModalState(() {}),
                        decoration: const InputDecoration(
                          labelText: 'Search Category',
                          prefixIcon: Icon(Icons.search, size: 18),
                        ),
                      ),
                      const SizedBox(height: 8),
                      DropdownButtonFormField<int>(
                        value: catId,
                        decoration: const InputDecoration(labelText: 'Category *'),
                        items: dropdownCategories
                            .map((c) => DropdownMenuItem(value: c.id, child: Text(c.name)))
                            .toList(),
                        onChanged: (v) => setModalState(() => catId = v),
                      ),
                      const SizedBox(height: 12),
                    ],
                    Container(
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFFF8DB),
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(color: const Color(0xFFF5D67B)),
                      ),
                      child: const Text(
                        'Provide front image(s) first. Disallowed: watermarks, fake copies, price tags, pixelated, inverted or blurry images.',
                        style: TextStyle(fontSize: 11.5, color: Color(0xFF6B4F06)),
                      ),
                    ),
                    const SizedBox(height: 10),
                    Row(
                      children: [
                        Expanded(
                          child: ChoiceChip(
                            label: const Center(child: Text('Pick Photo(s)', style: TextStyle(fontSize: 12))),
                            selected: imageTab == 0,
                            onSelected: (_) => setModalState(() => imageTab = 0),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: ChoiceChip(
                            label: const Center(child: Text('Image URL(s)', style: TextStyle(fontSize: 12))),
                            selected: imageTab == 1,
                            onSelected: (_) => setModalState(() => imageTab = 1),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 10),
                    if (imageTab == 0) ...[
                      OutlinedButton.icon(
                        onPressed: staging
                            ? null
                            : () async {
                                final picker = ImagePicker();
                                final files = await picker.pickMultiImage(imageQuality: 92);
                                if (files.isNotEmpty && ctx.mounted) {
                                  setModalState(() {
                                    for (final f in files) {
                                      if (!pickedPaths.contains(f.path)) pickedPaths.add(f.path);
                                    }
                                  });
                                }
                              },
                        icon: const Icon(Icons.add_photo_alternate_outlined),
                        label: const Text('+ Add Front Images'),
                      ),
                      if (pickedPaths.isNotEmpty) ...[
                        const SizedBox(height: 8),
                        Wrap(
                          spacing: 6,
                          runSpacing: 6,
                          children: [
                            for (int i = 0; i < pickedPaths.length; i++)
                              Stack(
                                children: [
                                  ClipRRect(
                                    borderRadius: BorderRadius.circular(8),
                                    child: Image.file(
                                      File(pickedPaths[i]),
                                      width: 56,
                                      height: 56,
                                      fit: BoxFit.cover,
                                    ),
                                  ),
                                  Positioned(
                                    top: 0,
                                    right: 0,
                                    child: GestureDetector(
                                      onTap: () => setModalState(() => pickedPaths.removeAt(i)),
                                      child: Container(
                                        decoration: const BoxDecoration(color: Colors.black54, shape: BoxShape.circle),
                                        padding: const EdgeInsets.all(2),
                                        child: const Icon(Icons.close, size: 12, color: Colors.white),
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                          ],
                        ),
                      ],
                    ] else ...[
                      Row(
                        children: [
                          Expanded(
                            child: TextField(
                              controller: imageUrlCtrl,
                              decoration: const InputDecoration(
                                labelText: 'Front Image URL',
                                hintText: 'https://...',
                              ),
                            ),
                          ),
                          const SizedBox(width: 6),
                          IconButton(
                            tooltip: 'Add URL',
                            onPressed: () {
                              final u = imageUrlCtrl.text.trim();
                              if (u.startsWith('http://') || u.startsWith('https://') || u.startsWith('/storage/')) {
                                setModalState(() {
                                  if (!imageUrls.contains(u)) imageUrls.add(u);
                                  imageUrlCtrl.clear();
                                });
                              }
                            },
                            icon: const Icon(Icons.add_circle, color: RiyanshTheme.forestAccent),
                          ),
                        ],
                      ),
                    ],
                    if (imageUrls.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Text(
                        '${imageUrls.length} Image Link(s) Ready',
                        style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700, color: RiyanshTheme.forestAccent),
                      ),
                    ],
                  ],
                ),
              ),
              actions: [
                TextButton(onPressed: staging ? null : () => Navigator.pop(ctx), child: const Text('Cancel')),
                ElevatedButton(
                  onPressed: staging || catId == null ? null : handleProceedToForm,
                  child: Text(staging ? 'Uploading...' : 'Open Add Product Form'),
                ),
              ],
            );
          }

          return AlertDialog(
            title: const Text('Add Craft Product'),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  if (imageUrls.isNotEmpty)
                    Container(
                      width: double.infinity,
                      margin: const EdgeInsets.only(bottom: 10),
                      padding: const EdgeInsets.all(8),
                      decoration: BoxDecoration(
                        color: const Color(0xA6CEE9D9),
                        borderRadius: BorderRadius.circular(10),
                      ),
                      child: Row(
                        children: [
                          const Icon(Icons.check_circle_outline, size: 16, color: RiyanshTheme.forestAccent),
                          const SizedBox(width: 6),
                          Expanded(
                            child: Text(
                              '${imageUrls.length} front image(s) attached',
                              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                            ),
                          ),
                          TextButton(
                            onPressed: () => setModalState(() => step = 0),
                            child: const Text('Edit Photos', style: TextStyle(fontSize: 11.5)),
                          ),
                        ],
                      ),
                    ),
                  if (vm.categories.isNotEmpty)
                    DropdownButtonFormField<int>(
                      value: catId,
                      decoration: const InputDecoration(labelText: 'Category *'),
                      items: vm.categories
                          .map((c) => DropdownMenuItem(value: c.id, child: Text(c.name)))
                          .toList(),
                      onChanged: (v) => setModalState(() => catId = v),
                    ),
                  const SizedBox(height: 8),
                  TextField(
                    controller: skuCtrl,
                    decoration: const InputDecoration(
                      labelText: 'Client SKU (Duplicates Allowed)',
                      helperText: 'Website unique Stock ID is auto-generated',
                    ),
                  ),
                  const SizedBox(height: 8),
                  TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Product Title *')),
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: mrpCtrl,
                          keyboardType: TextInputType.number,
                          onChanged: (_) => setModalState(() {}),
                          decoration: const InputDecoration(labelText: 'Regular MRP (₹) *'),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: TextField(
                          controller: saleCtrl,
                          keyboardType: TextInputType.number,
                          onChanged: (_) => setModalState(() {}),
                          decoration: const InputDecoration(labelText: 'Your Selling Price (₹)'),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: stockCtrl,
                          keyboardType: TextInputType.number,
                          decoration: const InputDecoration(labelText: 'Stock Qty *'),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: TextField(
                          controller: weightCtrl,
                          keyboardType: TextInputType.number,
                          onChanged: (_) => setModalState(() {}),
                          decoration: InputDecoration(
                            labelText: 'Weight (g, max ${(appState.platform.maxVendorProductWeightKg * 1000).toStringAsFixed(0)}) *',
                          ),
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 8),
                  TextField(controller: descCtrl, maxLines: 2, decoration: const InputDecoration(labelText: 'Short Description')),
                  const SizedBox(height: 10),
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.all(10),
                    decoration: BoxDecoration(
                      color: preview.exceedsMrp || !weightValid ? const Color(0xFFFFDAD6) : const Color(0xA6CEE9D9),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Your Selling Price: ${RiyanshTheme.formatInr(preview.sellerPrice)} • Bank Transfer: ${RiyanshTheme.formatInr(preview.bankTransferAmount)}',
                          style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                        ),
                        const SizedBox(height: 2),
                        Text(
                          preview.exceedsMrp
                              ? 'Selling Price + Shipping/Commission (${RiyanshTheme.formatInr(preview.websiteSalePrice)}) exceeds MRP!'
                              : !weightValid
                                  ? 'Weight must be > 0 and ≤ ${appState.platform.maxVendorProductWeightKg.toStringAsFixed(0)} kg.'
                                  : 'Customer return after dispatch deducts fixed ${RiyanshTheme.formatInr(preview.fixedReturnDeduction)}.',
                          style: const TextStyle(fontSize: 11),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            actions: [
              TextButton(onPressed: () => setModalState(() => step = 0), child: const Text('Back')),
              ElevatedButton(
                onPressed: preview.exceedsMrp || !weightValid || catId == null
                    ? null
                    : () async {
                        try {
                          await appState.vendorRepo.createProduct(
                            categoryId: catId!,
                            sku: skuCtrl.text,
                            name: nameCtrl.text,
                            regularPrice: mrp,
                            salePrice: sale,
                            stockQuantity: int.tryParse(stockCtrl.text) ?? 1,
                            weightGrams: weightG,
                            shortDescription: descCtrl.text,
                            imageUrls: imageUrls,
                          );
                          if (ctx.mounted) Navigator.pop(ctx);
                          await vm.loadAll(isApproved: true);
                          if (mounted) showAppSnack(context, 'QC passed! Product is now live in marketplace.');
                        } catch (e) {
                          if (mounted) showAppSnack(context, e.toString(), isError: true);
                        }
                      },
                child: const Text('Save Product'),
              ),
            ],
          );
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final appState = AppScope.of(context);
    final vendor = appState.user?.vendorProfile;
    final vm = _vm!;

    return Scaffold(
      appBar: AppBar(title: const Text('Vendor Operational Studio')),
      body: AnimatedBuilder(
        animation: vm,
        builder: (context, _) {
          return RefreshIndicator(
            onRefresh: () => vm.loadAll(isApproved: vendor?.isApproved ?? false),
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (vendor != null && !vendor.isApproved)
                  Card(
                    color: const Color(0xA6FFDCC2),
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          StatusChip(label: 'Application: ${vendor.approvalStatus}'),
                          const SizedBox(height: 8),
                          const Text(
                            'Your shop unlocks product uploads once Super Admin approves your KYC registration (no email OTP required; ₹0 subscription fee).',
                            style: TextStyle(fontSize: 12.5),
                          ),
                        ],
                      ),
                    ),
                  ),
                const SizedBox(height: 12),

                // Stats Bento
                Row(
                  children: [
                    _statCard('Products', '${vm.stats.productCount} / ∞', 'plans'),
                    const SizedBox(width: 10),
                    _statCard('Pending Orders', '${vm.stats.pendingOrdersCount}', 'orders'),
                  ],
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    _statCard('Bank Payouts', RiyanshTheme.formatInr(vm.stats.totalSales), 'payments'),
                    const SizedBox(width: 10),
                    _statCard('Return Deductions', RiyanshTheme.formatInr(vm.stats.returnDeductions), 'logs'),
                  ],
                ),
                const SizedBox(height: 16),

                if (vendor?.isApproved == true) ...[
                  ElevatedButton.icon(
                    onPressed: _showAddProductDialog,
                    icon: const Icon(Icons.add_circle_outline),
                    label: Text('Add New Product (Max ${appState.platform.maxVendorProductWeightKg.toStringAsFixed(0)} kg)'),
                  ),
                  const SizedBox(height: 16),
                ],

                const SizedBox(height: 16),

                // Studio Mode Switch (Incoming Orders vs My Craft Catalog)
                Row(
                  children: [
                    Expanded(
                      child: ChoiceChip(
                        label: Center(
                          child: Text(
                            'Orders (${vm.orders.length})',
                            style: TextStyle(
                              color: _activeTab == 0 ? Colors.white : RiyanshTheme.woodMedium,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                        selected: _activeTab == 0,
                        selectedColor: RiyanshTheme.forestAccent,
                        backgroundColor: RiyanshTheme.warmSurface,
                        onSelected: (_) => setState(() => _activeTab = 0),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: ChoiceChip(
                        label: Center(
                          child: Text(
                            'Craft Catalog (${vm.products.length})',
                            style: TextStyle(
                              color: _activeTab == 1 ? Colors.white : RiyanshTheme.woodMedium,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                        selected: _activeTab == 1,
                        selectedColor: RiyanshTheme.forestAccent,
                        backgroundColor: RiyanshTheme.warmSurface,
                        onSelected: (_) => setState(() => _activeTab = 1),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 14),

                if (_activeTab == 0) ...[
                  Text('Recent & Incoming Orders', style: RiyanshTheme.serifHeading(18)),
                  const SizedBox(height: 8),
                  SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    child: Row(
                      children: [
                        for (final stage in const [
                          ('all', 'All'),
                          ('pending', 'Pending'),
                          ('confirmed', 'Confirmed'),
                          ('processing', 'Ready to Pick'),
                        ])
                          Padding(
                            padding: const EdgeInsets.only(right: 8),
                            child: ChoiceChip(
                              label: Text(
                                stage.$2,
                                style: TextStyle(
                                  fontSize: 12,
                                  color: _orderStageFilter == stage.$1 ? Colors.white : RiyanshTheme.woodMedium,
                                ),
                              ),
                              selected: _orderStageFilter == stage.$1,
                              selectedColor: RiyanshTheme.forestAccent,
                              backgroundColor: RiyanshTheme.warmSurface,
                              onSelected: (_) => setState(() => _orderStageFilter = stage.$1),
                            ),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 10),
                  if (vm.orders.isEmpty)
                    const Card(
                      child: Padding(
                        padding: EdgeInsets.all(18),
                        child: Text('No studio orders yet.'),
                      ),
                    )
                  else
                    ...vm.orders.where((o) {
                      if (_orderStageFilter == 'all') return true;
                      return o.status == _orderStageFilter;
                    }).map((ord) => Card(
                          margin: const EdgeInsets.only(bottom: 10),
                          child: Padding(
                            padding: const EdgeInsets.all(14),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(
                                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                  children: [
                                    Text(ord.subOrderNumber, style: const TextStyle(fontWeight: FontWeight.w700)),
                                    StatusChip(label: ord.status),
                                  ],
                                ),
                                const SizedBox(height: 4),
                                Text(
                                  'Bank Transfer Amount: ${RiyanshTheme.formatInr(ord.vendorNetAmount)}',
                                  style: const TextStyle(fontWeight: FontWeight.w600, color: RiyanshTheme.forestGreen),
                                ),
                                if (ord.items.isNotEmpty) ...[
                                  const SizedBox(height: 6),
                                  ...ord.items.map((it) => Text(
                                        '• ${it.productName}${it.variantName != null ? ' (${it.variantName})' : ''} × ${it.quantity}',
                                        style: const TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary),
                                      )),
                                ],
                                if (ord.returnPayoutDeduction > 0)
                                  Text(
                                    'Return Deduction: -${RiyanshTheme.formatInr(ord.returnPayoutDeduction)}',
                                    style: const TextStyle(color: RiyanshTheme.danger, fontSize: 12),
                                  ),
                                if (ord.status == 'pending' || ord.status == 'confirmed')
                                  Padding(
                                    padding: const EdgeInsets.only(top: 10),
                                    child: Wrap(
                                      spacing: 8,
                                      children: [
                                        if (ord.status == 'pending')
                                          OutlinedButton(
                                            onPressed: () => vm.updateOrderStatus(ord.id, 'confirmed'),
                                            child: const Text('Accept Order'),
                                          ),
                                        if (ord.status == 'confirmed')
                                          ElevatedButton(
                                            onPressed: () => vm.updateOrderStatus(ord.id, 'processing'),
                                            child: const Text('Mark Ready to Pick'),
                                          ),
                                      ],
                                    ),
                                  ),
                              ],
                            ),
                          ),
                        )),
                ] else ...[
                  Text('My Craft Products', style: RiyanshTheme.serifHeading(18)),
                  const SizedBox(height: 8),
                  if (vm.products.isEmpty)
                    const Card(
                      child: Padding(
                        padding: EdgeInsets.all(18),
                        child: Text('No craft products uploaded yet. Tap "Add New Product" above to submit your first craft.'),
                      ),
                    )
                  else
                    ...vm.products.map((prod) => Card(
                          margin: const EdgeInsets.only(bottom: 10),
                          child: ListTile(
                            title: Text(prod.name, style: RiyanshTheme.serifHeading(14.5)),
                            subtitle: Text(
                              'Stock ID: ${prod.sku}${prod.clientSku != null && prod.clientSku!.isNotEmpty ? ' • Client: ${prod.clientSku}' : ''} • Qty: ${prod.stockQuantity} • Website: ${RiyanshTheme.formatInr(prod.displayPrice)}',
                              style: const TextStyle(fontSize: 12),
                            ),
                            trailing: StatusChip(label: prod.status),
                          ),
                        )),
                ],
              ],
            ),
          );
        },
      ),
    );
  }

  Widget _statCard(String label, String value, String iconPng) {
    return Expanded(
      child: Card(
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Row(
            children: [
              ThemePngIcon(iconPng, size: 28),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(label.toUpperCase(), style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w700, color: RiyanshTheme.terracotta)),
                    const SizedBox(height: 2),
                    Text(value, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700, color: RiyanshTheme.forestGreen)),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
