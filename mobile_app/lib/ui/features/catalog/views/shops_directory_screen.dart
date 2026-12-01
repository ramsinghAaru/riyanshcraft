import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../../domain/models/marketplace_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/status_chip.dart';

class ShopsDirectoryScreen extends StatefulWidget {
  const ShopsDirectoryScreen({super.key});

  @override
  State<ShopsDirectoryScreen> createState() => _ShopsDirectoryScreenState();
}

class _ShopsDirectoryScreenState extends State<ShopsDirectoryScreen> {
  List<ShopItem> _shops = const [];
  bool _loading = true;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_loading) _load();
  }

  Future<void> _load() async {
    try {
      final list = await AppScope.of(context).marketplaceRepo.fetchShops();
      setState(() {
        _shops = list;
        _loading = false;
      });
    } catch (_) {
      setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Verified Artisan Shops')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView.separated(
              padding: const EdgeInsets.all(16),
              itemCount: _shops.length,
              separatorBuilder: (_, __) => const SizedBox(height: 12),
              itemBuilder: (context, idx) {
                final shop = _shops[idx];
                return Card(
                  child: ListTile(
                    contentPadding: const EdgeInsets.all(14),
                    title: Text(shop.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                    subtitle: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (shop.locationLabel.isNotEmpty) Text(shop.locationLabel),
                        if (shop.tagline != null && shop.tagline!.isNotEmpty)
                          Padding(
                            padding: const EdgeInsets.only(top: 4),
                            child: Text(shop.tagline!, maxLines: 2, overflow: TextOverflow.ellipsis),
                          ),
                        const SizedBox(height: 6),
                        Wrap(
                          spacing: 8,
                          children: [
                            StatusChip(label: '${shop.productsCount} Crafts'),
                            StatusChip(
                              label: '★ ${shop.ratingAvg.toStringAsFixed(1)}',
                              background: RiyanshTheme.peachPill,
                              foreground: RiyanshTheme.terracotta,
                            ),
                          ],
                        ),
                      ],
                    ),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () => context.go('/catalog'),
                  ),
                );
              },
            ),
    );
  }
}
