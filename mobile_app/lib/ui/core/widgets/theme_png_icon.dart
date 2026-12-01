import 'package:flutter/material.dart';

class ThemePngIcon extends StatelessWidget {
  const ThemePngIcon(
    this.name, {
    super.key,
    this.size = 24,
    this.radius = 6,
  });

  final String name;
  final double size;
  final double radius;

  @override
  Widget build(BuildContext context) {
    return ClipRRect(
      borderRadius: BorderRadius.circular(radius),
      child: Image.asset(
        'assets/images/icons/$name.png',
        width: size,
        height: size,
        fit: BoxFit.contain,
      ),
    );
  }
}
