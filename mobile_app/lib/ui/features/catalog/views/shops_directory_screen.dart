import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../../domain/models/marketplace_models.dart';
import '../../../core/app_state.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/status_chip.dart';
import '../../../core/widgets/theme_png_icon.dart';

class ShopsDirectoryScreen extends StatefulWidget {
  const ShopsDirectoryScreen({super.key});

  @override
  State<ShopsDirectoryScreen> createState() => _ShopsDirectoryScreenState();
}

class _ShopsDirectoryScreenState extends State<ShopsDirectoryScreen> {
  List<ShopItem> _shops = const [];
  bool _loading = true;
  final Set<int> _likedShopIds = {};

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

  Future<void> _toggleShopLike(ShopItem shop) async {
    final appState = AppScope.of(context);
    if (appState.user == null) {
      context.push('/login');
      return;
    }
    try {
      final res = await appState.customerRepo.toggleShopLike(shop.id);
      if (!mounted) return;
      setState(() {
        if (res.liked) {
          _likedShopIds.add(shop.id);
        } else {
          _likedShopIds.remove(shop.id);
        }
        _shops = _shops
            .map((s) => s.id == shop.id
                ? ShopItem(
                    id: s.id,
                    name: s.name,
                    slug: s.slug,
                    tagline: s.tagline,
                    description: s.description,
                    logoPath: s.logoPath,
                    city: s.city,
                    state: s.state,
                    pincode: s.pincode,
                    ratingAvg: s.ratingAvg,
                    ratingCount: s.ratingCount,
                    productsCount: s.productsCount,
                    viewsCount: s.viewsCount,
                    likesCount: res.likesCount,
                    isLiked: res.liked,
                  )
                : s)
            .toList();
      });
      showAppSnack(context, res.message);
    } catch (e) {
      if (mounted) showAppSnack(context, e.toString(), isError: true);
    }
  }

  Future<void> _reviewShop(ShopItem shop) async {
    final appState = AppScope.of(context);
    if (appState.user == null) {
      context.push('/login');
      return;
    }
    var rating = 5;
    final titleCtrl = TextEditingController();
    final commentCtrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDlgState) => AlertDialog(
          title: Text('Review ${shop.name}'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Wrap(
                  spacing: 6,
                  children: [
                    for (final star in [5, 4, 3, 2, 1])
                      ChoiceChip(
                        visualDensity: VisualDensity.compact,
                        label: Text('$star ★'),
                        selected: rating == star,
                        onSelected: (_) => setDlgState(() => rating = star),
                      ),
                  ],
                ),
                const SizedBox(height: 8),
                TextField(controller: titleCtrl, decoration: const InputDecoration(labelText: 'Headline (optional)')),
                const SizedBox(height: 8),
                TextField(controller: commentCtrl, maxLines: 2, decoration: const InputDecoration(labelText: 'Your feedback')),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            ElevatedButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Submit')),
          ],
        ),
      ),
    );
    if (ok == true && mounted) {
      try {
        final res = await appState.customerRepo.submitShopReview(
          shopId: shop.id,
          rating: rating,
          title: titleCtrl.text,
          comment: commentCtrl.text,
        );
        if (!mounted) return;
        setState(() {
          _shops = _shops
              .map((s) => s.id == shop.id
                  ? ShopItem(
                      id: s.id,
                      name: s.name,
                      slug: s.slug,
                      tagline: s.tagline,
                      description: s.description,
                      logoPath: s.logoPath,
                      city: s.city,
                      state: s.state,
                      pincode: s.pincode,
                      ratingAvg: res.ratingAvg > 0 ? res.ratingAvg : s.ratingAvg,
                      ratingCount: res.ratingCount > 0 ? res.ratingCount : s.ratingCount + 1,
                      productsCount: s.productsCount,
                      viewsCount: s.viewsCount,
                      likesCount: s.likesCount,
                      isLiked: s.isLiked,
                    )
                  : s)
              .toList();
        });
        showAppSnack(context, 'Vendor review saved!');
      } catch (e) {
        if (mounted) showAppSnack(context, e.toString(), isError: true);
      }
    }
    titleCtrl.dispose();
    commentCtrl.dispose();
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
                final liked = _likedShopIds.contains(shop.id) || shop.isLiked;
                return Card(
                  child: Padding(
                    padding: const EdgeInsets.all(14),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(shop.name, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15.5)),
                                  if (shop.locationLabel.isNotEmpty)
                                    Text(shop.locationLabel, style: const TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary)),
                                ],
                              ),
                            ),
                            IconButton(
                              tooltip: liked ? 'Unlike Atelier' : 'Like Atelier',
                              onPressed: () => _toggleShopLike(shop),
                              icon: ThemePngIcon(
                                liked ? 'wishlist-active' : 'wishlist',
                                size: 22,
                              ),
                            ),
                          ],
                        ),
                        if (shop.tagline != null && shop.tagline!.isNotEmpty) ...[
                          const SizedBox(height: 4),
                          Text(shop.tagline!, maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12.5)),
                        ],
                        const SizedBox(height: 8),
                        Wrap(
                          spacing: 8,
                          runSpacing: 6,
                          children: [
                            StatusChip(
                              leading: const ThemePngIcon('categories', size: 13, radius: 3),
                              label: '${shop.productsCount} Crafts',
                            ),
                            StatusChip(
                              leading: const ThemePngIcon('view', size: 13, radius: 3),
                              label: '${shop.viewsCount}',
                            ),
                            StatusChip(
                              leading: ThemePngIcon(liked ? 'wishlist-active' : 'like', size: 13, radius: 3),
                              label: '${shop.likesCount}',
                            ),
                            StatusChip(
                              leading: const ThemePngIcon('star', size: 13, radius: 3),
                              label: '${shop.ratingAvg.toStringAsFixed(1)} (${shop.ratingCount})',
                              background: RiyanshTheme.peachPill,
                              foreground: RiyanshTheme.terracotta,
                            ),
                          ],
                        ),
                        const SizedBox(height: 10),
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            OutlinedButton.icon(
                              onPressed: () => _reviewShop(shop),
                              icon: const Icon(Icons.rate_review_outlined, size: 15),
                              label: const Text('Review Shop'),
                            ),
                            ElevatedButton(
                              onPressed: () {
                                AppScope.of(context).marketplaceRepo.recordShopView(shop.id);
                                context.go('/catalog?shop=${shop.slug}');
                              },
                              child: const Text('Browse Crafts →'),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                );
              },
            ),
    );
  }
}
