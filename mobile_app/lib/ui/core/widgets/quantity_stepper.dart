import 'package:flutter/material.dart';

import '../theme.dart';
import 'theme_png_icon.dart';

class QuantityStepper extends StatelessWidget {
  const QuantityStepper({
    super.key,
    required this.quantity,
    this.min = 1,
    this.max = 999,
    this.onDecrement,
    this.onIncrement,
    this.compact = false,
  });

  final int quantity;
  final int min;
  final int max;
  final VoidCallback? onDecrement;
  final VoidCallback? onIncrement;
  final bool compact;

  @override
  Widget build(BuildContext context) {
    final canDec = quantity > min && onDecrement != null;
    final canInc = quantity < max && onIncrement != null;
    final btnSize = compact ? 28.0 : 32.0;
    final iconSize = compact ? 18.0 : 20.0;

    return Container(
      padding: EdgeInsets.symmetric(horizontal: compact ? 4 : 6, vertical: compact ? 3 : 4),
      decoration: BoxDecoration(
        color: RiyanshTheme.warmSurface,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: RiyanshTheme.linenBorder),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          InkWell(
            onTap: canDec ? onDecrement : null,
            borderRadius: BorderRadius.circular(8),
            child: Opacity(
              opacity: canDec ? 1.0 : 0.35,
              child: SizedBox(
                width: btnSize,
                height: btnSize,
                child: Center(
                  child: ThemePngIcon('minus', size: iconSize, radius: 5),
                ),
              ),
            ),
          ),
          ConstrainedBox(
            constraints: BoxConstraints(minWidth: compact ? 24 : 30),
            child: Text(
              '$quantity',
              textAlign: TextAlign.center,
              style: TextStyle(
                fontWeight: FontWeight.w700,
                fontSize: compact ? 13 : 14,
                color: RiyanshTheme.textPrimary,
              ),
            ),
          ),
          InkWell(
            onTap: canInc ? onIncrement : null,
            borderRadius: BorderRadius.circular(8),
            child: Opacity(
              opacity: canInc ? 1.0 : 0.35,
              child: SizedBox(
                width: btnSize,
                height: btnSize,
                child: Center(
                  child: ThemePngIcon('plus', size: iconSize, radius: 5),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
