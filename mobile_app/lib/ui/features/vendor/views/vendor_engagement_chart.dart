import 'dart:math' as math;

import 'package:flutter/material.dart';

import '../../../../domain/models/marketplace_models.dart';
import '../../../core/theme.dart';
import '../../../core/widgets/theme_png_icon.dart';

class VendorEngagementChart extends StatefulWidget {
  const VendorEngagementChart({
    super.key,
    required this.series,
    this.topProducts = const [],
    this.days = 14,
    this.onDaysChanged,
    this.liveEnabled = true,
    this.onToggleLive,
    this.onRefresh,
  });

  final List<EngagementPoint> series;
  final List<ProductItem> topProducts;
  final int days;
  final ValueChanged<int>? onDaysChanged;
  final bool liveEnabled;
  final VoidCallback? onToggleLive;
  final VoidCallback? onRefresh;

  @override
  State<VendorEngagementChart> createState() => _VendorEngagementChartState();
}

class _VendorEngagementChartState extends State<VendorEngagementChart> {
  bool _showViews = true;
  bool _showLikes = true;
  bool _showReviews = true;

  @override
  Widget build(BuildContext context) {
    final totalViews = widget.series.fold<int>(0, (s, p) => s + p.views);
    final totalLikes = widget.series.fold<int>(0, (s, p) => s + p.likes);
    final totalReviews = widget.series.fold<int>(0, (s, p) => s + p.reviews);

    var maxProductVal = 1;
    for (final p in widget.topProducts) {
      maxProductVal = math.max(maxProductVal, math.max(p.viewsCount, math.max(p.likesCount, p.ratingCount)));
    }

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Flexible(
                            child: Text(
                              'Live Views, Likes & Reviews',
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: RiyanshTheme.serifHeading(16),
                            ),
                          ),
                          if (widget.liveEnabled) ...[
                            const SizedBox(width: 8),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                              decoration: BoxDecoration(
                                color: RiyanshTheme.mintPill,
                                borderRadius: BorderRadius.circular(999),
                              ),
                              child: const Text(
                                'LIVE 15s',
                                style: TextStyle(
                                  fontSize: 9.5,
                                  fontWeight: FontWeight.w800,
                                  color: RiyanshTheme.forestGreen,
                                ),
                              ),
                            ),
                          ],
                        ],
                      ),
                      const SizedBox(height: 2),
                      const Text(
                        'Real-time customer interaction graph across products & storefront',
                        style: TextStyle(fontSize: 11.5, color: RiyanshTheme.textSecondary),
                      ),
                    ],
                  ),
                ),
                if (widget.onRefresh != null)
                  IconButton(
                    tooltip: 'Refresh Live Metrics',
                    onPressed: widget.onRefresh,
                    icon: const Icon(Icons.refresh_rounded, size: 20, color: RiyanshTheme.forestGreen),
                  ),
              ],
            ),
            const SizedBox(height: 8),

            // Days switcher & Live toggle
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: [
                if (widget.onDaysChanged != null)
                  for (final d in const [7, 14, 30])
                    ChoiceChip(
                      visualDensity: VisualDensity.compact,
                      label: Text('${d}D', style: const TextStyle(fontSize: 11)),
                      selected: widget.days == d,
                      selectedColor: RiyanshTheme.forestGreen,
                      labelStyle: TextStyle(
                        color: widget.days == d ? Colors.white : RiyanshTheme.textPrimary,
                        fontWeight: FontWeight.w700,
                      ),
                      onSelected: (_) => widget.onDaysChanged!(d),
                    ),
                if (widget.onToggleLive != null)
                  ActionChip(
                    visualDensity: VisualDensity.compact,
                    avatar: Icon(
                      widget.liveEnabled ? Icons.sensors : Icons.sensors_off,
                      size: 14,
                      color: widget.liveEnabled ? RiyanshTheme.forestGreen : RiyanshTheme.textSecondary,
                    ),
                    label: Text(
                      widget.liveEnabled ? 'Auto-Sync On' : 'Auto-Sync Off',
                      style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600),
                    ),
                    onPressed: widget.onToggleLive,
                  ),
              ],
            ),
            const SizedBox(height: 8),

            // Interactive Series Toggles
            Wrap(
              spacing: 8,
              runSpacing: 6,
              children: [
                FilterChip(
                  visualDensity: VisualDensity.compact,
                  selected: _showViews,
                  selectedColor: RiyanshTheme.forestGreen.withValues(alpha: 0.16),
                  avatar: const ThemePngIcon('view', size: 15, radius: 4),
                  label: Text('Views ($totalViews)', style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700)),
                  onSelected: (v) {
                    if (!v && !_showLikes && !_showReviews) return;
                    setState(() => _showViews = v);
                  },
                ),
                FilterChip(
                  visualDensity: VisualDensity.compact,
                  selected: _showLikes,
                  selectedColor: RiyanshTheme.danger.withValues(alpha: 0.14),
                  avatar: const ThemePngIcon('wishlist-active', size: 15, radius: 4),
                  label: Text('Likes ($totalLikes)', style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700)),
                  onSelected: (v) {
                    if (!_showViews && !v && !_showReviews) return;
                    setState(() => _showLikes = v);
                  },
                ),
                FilterChip(
                  visualDensity: VisualDensity.compact,
                  selected: _showReviews,
                  selectedColor: const Color(0xFFD97706).withValues(alpha: 0.16),
                  avatar: const ThemePngIcon('star', size: 15, radius: 4),
                  label: Text('Reviews ($totalReviews)', style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w700)),
                  onSelected: (v) {
                    if (!_showViews && !_showLikes && !v) return;
                    setState(() => _showReviews = v);
                  },
                ),
              ],
            ),
            const SizedBox(height: 12),

            // Multi-Series CustomPaint Graph
            SizedBox(
              height: 170,
              width: double.infinity,
              child: widget.series.isEmpty
                  ? Container(
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: RiyanshTheme.creamSurface,
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(color: RiyanshTheme.linenBorder),
                      ),
                      child: const Text(
                        'Waiting for customer views, likes & reviews activity.',
                        style: TextStyle(fontSize: 12, color: RiyanshTheme.textSecondary),
                      ),
                    )
                  : CustomPaint(
                      painter: _EngagementLinePainter(
                        series: widget.series,
                        showViews: _showViews,
                        showLikes: _showLikes,
                        showReviews: _showReviews,
                      ),
                    ),
            ),

            if (widget.series.isNotEmpty) ...[
              const SizedBox(height: 4),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(widget.series.first.label, style: const TextStyle(fontSize: 10, color: RiyanshTheme.textMuted)),
                  if (widget.series.length > 2)
                    Text(
                      widget.series[widget.series.length ~/ 2].label,
                      style: const TextStyle(fontSize: 10, color: RiyanshTheme.textMuted),
                    ),
                  Text(widget.series.last.label, style: const TextStyle(fontSize: 10, color: RiyanshTheme.textMuted)),
                ],
              ),
            ],

            // Product-Wise Views / Likes / Reviews Horizontal Comparison Bars
            if (widget.topProducts.isNotEmpty) ...[
              const Divider(height: 22),
              const Text(
                'TOP PRODUCTS ENGAGEMENT',
                style: TextStyle(fontSize: 10, fontWeight: FontWeight.w800, letterSpacing: 1.0, color: RiyanshTheme.terracottaClay),
              ),
              const SizedBox(height: 8),
              for (final p in widget.topProducts.take(5)) ...[
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Expanded(
                            child: Text(
                              p.name,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                            ),
                          ),
                          const SizedBox(width: 6),
                          Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              const ThemePngIcon('view', size: 13, radius: 3),
                              const SizedBox(width: 3),
                              Text('${p.viewsCount}', style: const TextStyle(fontSize: 10.5, fontWeight: FontWeight.w600, color: RiyanshTheme.textSecondary)),
                              const SizedBox(width: 7),
                              const ThemePngIcon('like', size: 13, radius: 3),
                              const SizedBox(width: 3),
                              Text('${p.likesCount}', style: const TextStyle(fontSize: 10.5, fontWeight: FontWeight.w600, color: RiyanshTheme.textSecondary)),
                              const SizedBox(width: 7),
                              const ThemePngIcon('star', size: 13, radius: 3),
                              const SizedBox(width: 3),
                              Text('${p.ratingAvg.toStringAsFixed(1)} (${p.ratingCount})', style: const TextStyle(fontSize: 10.5, fontWeight: FontWeight.w600, color: RiyanshTheme.textSecondary)),
                            ],
                          ),
                        ],
                      ),
                      const SizedBox(height: 4),
                      ClipRRect(
                        borderRadius: BorderRadius.circular(4),
                        child: LinearProgressIndicator(
                          value: p.viewsCount / maxProductVal,
                          minHeight: 5,
                          backgroundColor: RiyanshTheme.sandSurface,
                          color: RiyanshTheme.forestGreen,
                        ),
                      ),
                      const SizedBox(height: 3),
                      ClipRRect(
                        borderRadius: BorderRadius.circular(4),
                        child: LinearProgressIndicator(
                          value: p.likesCount / maxProductVal,
                          minHeight: 4,
                          backgroundColor: const Color(0xFFF5E1E1),
                          color: RiyanshTheme.danger,
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ],
          ],
        ),
      ),
    );
  }
}

class _EngagementLinePainter extends CustomPainter {
  _EngagementLinePainter({
    required this.series,
    required this.showViews,
    required this.showLikes,
    required this.showReviews,
  });

  final List<EngagementPoint> series;
  final bool showViews;
  final bool showLikes;
  final bool showReviews;

  @override
  void paint(Canvas canvas, Size size) {
    const padL = 28.0;
    const padR = 8.0;
    const padT = 10.0;
    const padB = 8.0;
    final chartW = math.max(10.0, size.width - padL - padR);
    final chartH = math.max(10.0, size.height - padT - padB);

    var maxVal = 4;
    for (final pt in series) {
      if (showViews) maxVal = math.max(maxVal, pt.views);
      if (showLikes) maxVal = math.max(maxVal, pt.likes);
      if (showReviews) maxVal = math.max(maxVal, pt.reviews);
    }

    final gridPaint = Paint()
      ..color = RiyanshTheme.linenBorder
      ..strokeWidth = 1;

    final textPainter = TextPainter(textDirection: TextDirection.ltr);
    for (var i = 0; i <= 4; i++) {
      final t = i / 4.0;
      final y = padT + chartH * (1 - t);
      canvas.drawLine(Offset(padL, y), Offset(padL + chartW, y), gridPaint);
      final label = (maxVal * t).round().toString();
      textPainter.text = TextSpan(
        text: label,
        style: const TextStyle(fontSize: 9.5, color: RiyanshTheme.textMuted),
      );
      textPainter.layout();
      textPainter.paint(canvas, Offset(math.max(0, padL - textPainter.width - 5), y - textPainter.height / 2));
    }

    Offset pointFor(int idx, int val) {
      final x = series.length <= 1
          ? padL + chartW / 2
          : padL + (idx / (series.length - 1)) * chartW;
      final y = padT + chartH - (math.min(val, maxVal) / maxVal) * chartH;
      return Offset(x, y);
    }

    void drawSeries(List<int> values, Color color, {bool fill = false}) {
      if (values.isEmpty) return;
      final path = Path();
      final fillPath = Path();
      final pts = <Offset>[];

      for (var i = 0; i < values.length; i++) {
        final pt = pointFor(i, values[i]);
        pts.add(pt);
        if (i == 0) {
          path.moveTo(pt.dx, pt.dy);
          fillPath.moveTo(pt.dx, padT + chartH);
          fillPath.lineTo(pt.dx, pt.dy);
        } else {
          path.lineTo(pt.dx, pt.dy);
          fillPath.lineTo(pt.dx, pt.dy);
        }
      }

      if (fill && pts.isNotEmpty) {
        fillPath.lineTo(pts.last.dx, padT + chartH);
        fillPath.close();
        canvas.drawPath(
          fillPath,
          Paint()
            ..color = color.withValues(alpha: 0.14)
            ..style = PaintingStyle.fill,
        );
      }

      canvas.drawPath(
        path,
        Paint()
          ..color = color
          ..strokeWidth = 2.4
          ..style = PaintingStyle.stroke
          ..strokeCap = StrokeCap.round
          ..strokeJoin = StrokeJoin.round,
      );

      final dotFill = Paint()..color = color;
      final dotStroke = Paint()
        ..color = Colors.white
        ..strokeWidth = 1.2
        ..style = PaintingStyle.stroke;

      for (final pt in pts) {
        canvas.drawCircle(pt, 3.2, dotFill);
        canvas.drawCircle(pt, 3.2, dotStroke);
      }
    }

    if (showViews) {
      drawSeries(series.map((e) => e.views).toList(), RiyanshTheme.forestGreen, fill: true);
    }
    if (showLikes) {
      drawSeries(series.map((e) => e.likes).toList(), RiyanshTheme.danger);
    }
    if (showReviews) {
      drawSeries(series.map((e) => e.reviews).toList(), const Color(0xFFD97706));
    }
  }

  @override
  bool shouldRepaint(covariant _EngagementLinePainter oldDelegate) {
    return oldDelegate.series != series ||
        oldDelegate.showViews != showViews ||
        oldDelegate.showLikes != showLikes ||
        oldDelegate.showReviews != showReviews;
  }
}
