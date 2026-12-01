/// Central environment configuration for RIYANSH LIVING mobile clients.
class AppConfig {
  const AppConfig._();

  static const String siteBaseUrl = String.fromEnvironment(
    'SITE_BASE_URL',
    defaultValue: 'https://riyanshliving.in',
  );

  static String get apiBaseUrl {
    final trimmed = siteBaseUrl.endsWith('/')
        ? siteBaseUrl.substring(0, siteBaseUrl.length - 1)
        : siteBaseUrl;
    return '$trimmed/api/v1';
  }

  static String resolveMediaUrl(String? path) {
    if (path == null || path.trim().isEmpty) {
      return '';
    }
    final clean = path.trim();
    if (clean.startsWith('http://') || clean.startsWith('https://')) {
      return clean;
    }
    final host = siteBaseUrl.endsWith('/')
        ? siteBaseUrl.substring(0, siteBaseUrl.length - 1)
        : siteBaseUrl;
    if (clean.startsWith('/')) {
      return '$host$clean';
    }
    return '$host/$clean';
  }
}

double parseDouble(dynamic value, [double fallback = 0.0]) {
  if (value == null) return fallback;
  if (value is num) return value.toDouble();
  return double.tryParse(value.toString()) ?? fallback;
}

int parseInt(dynamic value, [int fallback = 0]) {
  if (value == null) return fallback;
  if (value is int) return value;
  if (value is num) return value.toInt();
  return int.tryParse(value.toString()) ?? fallback;
}

bool parseBool(dynamic value, [bool fallback = false]) {
  if (value == null) return fallback;
  if (value is bool) return value;
  if (value is num) return value != 0;
  final s = value.toString().trim().toLowerCase();
  if (s == '1' || s == 'true' || s == 'yes') return true;
  if (s == '0' || s == 'false' || s == 'no') return false;
  return fallback;
}
