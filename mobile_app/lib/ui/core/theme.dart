import 'package:flutter/material.dart';

/// Exact RIYANSH LIVING Web + Stitch ('Warm Artisanal Tactility') design tokens.
class RiyanshTheme {
  const RiyanshTheme._();

  // Website CSS tokens (resources/css/app.css)
  static const Color ivory = Color(0xFFFCF9F8); // --color-canvas
  static const Color creamSurface = Color(0xFFF8F5EF); // --color-cream
  static const Color linenCanvas = Color(0xFFFCF9F8);
  static const Color warmSurface = Color(0xFFF8F5EF);
  static const Color sandSurface = Color(0xFFF0EDED); // --color-sand
  static const Color surfaceLow = Color(0xFFF8F5EF);
  static const Color linenBorder = Color(0xFFE9DFD0); // --color-beige
  static const Color artisanalBorder = Color(0x29765438); // rgba(118,84,56,0.16)
  static const Color woodDark = Color(0xFF3D2210);
  static const Color woodMedium = Color(0xFF765438); // --color-wood
  static const Color forestGreen = Color(0xFF10271D); // --color-forest
  static const Color forestAccent = Color(0xFF263D32); // --color-forest-container
  static const Color forestDark = Color(0xFF082016); // --color-forest-dark
  static const Color mintPill = Color(0xFFCEE9D9);
  static const Color terracotta = Color(0xFF765438); // --color-wood
  static const Color terracottaClay = Color(0xFF7A573B); // --color-wood-light
  static const Color peachPill = Color(0xFFFFDCC2);
  static const Color textPrimary = Color(0xFF1B1C1C); // --color-espresso
  static const Color textSecondary = Color(0xFF424844); // --color-muted-ink
  static const Color textMuted = Color(0xFF727974);
  static const Color danger = Color(0xFFBA1A1A);

  static const String sansFamily = 'PlusJakartaSans';
  static const String serifFamily = 'PlayfairDisplay';

  static TextStyle serifHeading(
    double size, {
    Color color = textPrimary,
    FontWeight weight = FontWeight.w600,
    double height = 1.22,
  }) {
    return TextStyle(
      fontFamily: serifFamily,
      fontSize: size,
      fontWeight: weight,
      color: color,
      height: height,
      letterSpacing: -0.25,
    );
  }

  static BoxDecoration artisanalCardDecoration({
    Color color = Colors.white,
    double radius = 16,
    Color borderColor = artisanalBorder,
  }) {
    return BoxDecoration(
      color: color,
      borderRadius: BorderRadius.circular(radius),
      border: Border.all(color: borderColor),
      boxShadow: const [
        BoxShadow(
          color: Color(0x0A242424),
          blurRadius: 3,
          offset: Offset(0, 1),
        ),
        BoxShadow(
          color: Color(0x0B765438),
          blurRadius: 12,
          offset: Offset(0, 4),
        ),
      ],
    );
  }

  static String formatInr(double amount) {
    final abs = amount.abs().toStringAsFixed(2);
    final sign = amount < 0 ? '-' : '';
    return '$sign₹$abs';
  }

  static ThemeData buildLightTheme() {
    final scheme = ColorScheme.fromSeed(
      seedColor: forestGreen,
      primary: forestGreen,
      onPrimary: Colors.white,
      secondary: woodMedium,
      onSecondary: Colors.white,
      tertiary: forestAccent,
      surface: ivory,
      onSurface: textPrimary,
      error: danger,
      outline: linenBorder,
    );

    const baseSans = TextStyle(fontFamily: sansFamily, color: textPrimary);
    final textTheme = TextTheme(
      displayLarge: serifHeading(32, weight: FontWeight.w700),
      displayMedium: serifHeading(26, weight: FontWeight.w600),
      displaySmall: serifHeading(22, weight: FontWeight.w600),
      headlineLarge: serifHeading(24, weight: FontWeight.w600),
      headlineMedium: serifHeading(20, weight: FontWeight.w600),
      headlineSmall: serifHeading(18, weight: FontWeight.w600),
      titleLarge: baseSans.copyWith(fontSize: 17, fontWeight: FontWeight.w700, height: 1.3),
      titleMedium: baseSans.copyWith(fontSize: 15, fontWeight: FontWeight.w600, height: 1.35),
      titleSmall: baseSans.copyWith(fontSize: 13.5, fontWeight: FontWeight.w600, height: 1.35),
      bodyLarge: baseSans.copyWith(fontSize: 15, fontWeight: FontWeight.w400, height: 1.5),
      bodyMedium: baseSans.copyWith(fontSize: 13.5, fontWeight: FontWeight.w400, height: 1.45),
      bodySmall: baseSans.copyWith(fontSize: 12, fontWeight: FontWeight.w400, color: textSecondary, height: 1.4),
      labelLarge: baseSans.copyWith(fontSize: 13.5, fontWeight: FontWeight.w600, letterSpacing: 0.1),
      labelMedium: baseSans.copyWith(fontSize: 12, fontWeight: FontWeight.w600, letterSpacing: 0.2),
      labelSmall: baseSans.copyWith(fontSize: 10.5, fontWeight: FontWeight.w700, letterSpacing: 0.6, color: textMuted),
    );

    return ThemeData(
      useMaterial3: true,
      fontFamily: sansFamily,
      colorScheme: scheme,
      textTheme: textTheme,
      scaffoldBackgroundColor: ivory,
      dividerTheme: const DividerThemeData(
        color: sandSurface,
        thickness: 1,
      ),
      appBarTheme: AppBarTheme(
        backgroundColor: ivory,
        foregroundColor: textPrimary,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        scrolledUnderElevation: 0.5,
        centerTitle: false,
        titleTextStyle: serifHeading(19, color: forestGreen, weight: FontWeight.w600),
        shape: const Border(bottom: BorderSide(color: linenBorder, width: 0.8)),
      ),
      cardTheme: CardThemeData(
        color: Colors.white,
        surfaceTintColor: Colors.transparent,
        elevation: 1,
        shadowColor: const Color(0x14765438),
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: const BorderSide(color: artisanalBorder, width: 1),
        ),
      ),
      chipTheme: ChipThemeData(
        backgroundColor: creamSurface,
        selectedColor: forestGreen,
        surfaceTintColor: Colors.transparent,
        labelStyle: const TextStyle(
          fontFamily: sansFamily,
          fontSize: 12,
          fontWeight: FontWeight.w600,
          color: textPrimary,
        ),
        secondaryLabelStyle: const TextStyle(
          fontFamily: sansFamily,
          fontSize: 12,
          fontWeight: FontWeight.w600,
          color: Colors.white,
        ),
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
        side: const BorderSide(color: linenBorder),
        shape: const StadiumBorder(),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: Colors.white,
        labelStyle: const TextStyle(fontFamily: sansFamily, fontSize: 13, color: textSecondary),
        hintStyle: const TextStyle(fontFamily: sansFamily, fontSize: 13, color: textMuted),
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: const BorderSide(color: linenBorder),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: const BorderSide(color: linenBorder),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: const BorderSide(color: forestAccent, width: 1.6),
        ),
        errorBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: const BorderSide(color: danger, width: 1.2),
        ),
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: forestGreen,
          foregroundColor: Colors.white,
          disabledBackgroundColor: sandSurface,
          disabledForegroundColor: textMuted,
          elevation: 0,
          minimumSize: const Size(0, 44),
          padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 12),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(12),
          ),
          textStyle: const TextStyle(
            fontFamily: sansFamily,
            fontWeight: FontWeight.w600,
            fontSize: 13.5,
            letterSpacing: 0.1,
          ),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: forestGreen,
          foregroundColor: Colors.white,
          elevation: 0,
          minimumSize: const Size(0, 44),
          padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 12),
          shape: const StadiumBorder(),
          textStyle: const TextStyle(
            fontFamily: sansFamily,
            fontWeight: FontWeight.w600,
            fontSize: 13.5,
          ),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: forestGreen,
          backgroundColor: Colors.white,
          side: const BorderSide(color: linenBorder, width: 1.2),
          elevation: 0,
          minimumSize: const Size(0, 44),
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 11),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(12),
          ),
          textStyle: const TextStyle(
            fontFamily: sansFamily,
            fontWeight: FontWeight.w600,
            fontSize: 13.5,
          ),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          foregroundColor: forestGreen,
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
          textStyle: const TextStyle(
            fontFamily: sansFamily,
            fontWeight: FontWeight.w600,
            fontSize: 13,
          ),
        ),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        indicatorColor: mintPill,
        elevation: 0,
        height: 68,
        labelTextStyle: WidgetStateProperty.resolveWith((states) {
          final selected = states.contains(WidgetState.selected);
          return TextStyle(
            fontFamily: sansFamily,
            fontSize: 11.5,
            fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
            color: selected ? forestGreen : textSecondary,
          );
        }),
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(20),
          side: const BorderSide(color: linenBorder),
        ),
        titleTextStyle: serifHeading(20, color: forestGreen),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: forestGreen,
        contentTextStyle: const TextStyle(
          fontFamily: sansFamily,
          color: Colors.white,
          fontSize: 13,
          fontWeight: FontWeight.w500,
        ),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    );
  }
}
