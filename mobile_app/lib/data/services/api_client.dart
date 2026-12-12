import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import '../../config/app_config.dart';
import 'token_storage_service.dart';

class ApiException implements Exception {
  const ApiException(
    this.message, {
    this.statusCode,
    this.retryAfterSeconds,
  });

  final String message;
  final int? statusCode;
  final int? retryAfterSeconds;

  @override
  String toString() => message;
}

class ApiClient {
  ApiClient({
    required TokenStorageService tokenStorage,
    http.Client? httpClient,
  })  : _tokenStorage = tokenStorage,
        _http = httpClient ?? http.Client();

  final TokenStorageService _tokenStorage;
  final http.Client _http;

  Future<Map<String, String>> _buildHeaders({bool jsonBody = true, String? authToken}) async {
    final token = authToken ?? await _tokenStorage.readToken();
    return {
      HttpHeaders.acceptHeader: 'application/json',
      if (jsonBody) HttpHeaders.contentTypeHeader: 'application/json; charset=UTF-8',
      if (token != null) HttpHeaders.authorizationHeader: 'Bearer $token',
    };
  }

  Uri _uri(String path, [Map<String, String>? query]) {
    final normalized = path.startsWith('/') ? path : '/$path';
    final raw = '${AppConfig.apiBaseUrl}$normalized';
    final uri = Uri.parse(raw);
    if (query == null || query.isEmpty) return uri;
    return uri.replace(queryParameters: query);
  }

  static const Duration _requestTimeout = Duration(seconds: 20);

  Future<Map<String, dynamic>> _send(Future<http.Response> Function() requestFn) async {
    Object? lastError;
    for (int attempt = 0; attempt < 2; attempt++) {
      try {
        final response = await requestFn().timeout(_requestTimeout);
        return _decodeResponse(response);
      } on TimeoutException catch (e) {
        lastError = e;
        if (attempt == 0) {
          await Future<void>.delayed(const Duration(milliseconds: 450));
          continue;
        }
        throw const ApiException(
          'Connection timed out while contacting riyanshliving.in. Please check your internet and try again.',
        );
      } on HandshakeException {
        throw const ApiException(
          'Secure HTTPS (SSL) connection to riyanshliving.in failed. Please ensure AutoSSL is enabled on cPanel.',
        );
      } on TlsException {
        throw const ApiException(
          'Secure HTTPS (SSL) connection to riyanshliving.in failed. Please ensure AutoSSL is enabled on cPanel.',
        );
      } on SocketException catch (e) {
        lastError = e;
        if (attempt == 0) {
          await Future<void>.delayed(const Duration(milliseconds: 450));
          continue;
        }
        throw ApiException(_friendlySocketMessage(e.toString()));
      } on http.ClientException catch (e) {
        final text = e.toString();
        if (text.contains('HandshakeException') || text.contains('CERTIFICATE_VERIFY_FAILED')) {
          throw const ApiException(
            'Secure HTTPS (SSL) connection to riyanshliving.in failed. Please ensure AutoSSL is enabled on cPanel.',
          );
        }
        lastError = e;
        if (attempt == 0) {
          await Future<void>.delayed(const Duration(milliseconds: 450));
          continue;
        }
        throw ApiException(_friendlySocketMessage(text));
      }
    }
    throw ApiException(_friendlySocketMessage(lastError?.toString() ?? ''));
  }

  String _friendlySocketMessage(String raw) {
    final lower = raw.toLowerCase();
    if (lower.contains('errno = 101') || lower.contains('network is unreachable')) {
      return 'Internet / server network is unreachable (Code 101). Turn Mobile Data or Wi-Fi OFF/ON (or disable Private DNS / try another network) and tap Retry.';
    }
    if (lower.contains('failed host lookup')) {
      return 'Could not resolve riyanshliving.in. Please check your internet or DNS connection and tap Retry.';
    }
    return 'Unable to connect to riyanshliving.in right now. Please check your internet connection and tap Retry.';
  }

  Future<Map<String, dynamic>> get(
    String path, {
    Map<String, String>? query,
  }) async {
    return _send(() async {
      return _http.get(
        _uri(path, query),
        headers: await _buildHeaders(jsonBody: false),
      );
    });
  }

  Future<Map<String, dynamic>> post(
    String path, {
    Map<String, dynamic>? body,
  }) async {
    return _send(() async {
      return _http.post(
        _uri(path),
        headers: await _buildHeaders(),
        body: jsonEncode(body ?? const <String, dynamic>{}),
      );
    });
  }

  Future<Map<String, dynamic>> put(
    String path, {
    Map<String, dynamic>? body,
    String? authToken,
  }) async {
    return _send(() async {
      return _http.put(
        _uri(path),
        headers: await _buildHeaders(authToken: authToken),
        body: jsonEncode(body ?? const <String, dynamic>{}),
      );
    });
  }

  Future<Map<String, dynamic>> patch(
    String path, {
    Map<String, dynamic>? body,
  }) async {
    return _send(() async {
      return _http.patch(
        _uri(path),
        headers: await _buildHeaders(),
        body: jsonEncode(body ?? const <String, dynamic>{}),
      );
    });
  }

  Future<Map<String, dynamic>> delete(String path, {String? authToken}) async {
    return _send(() async {
      return _http.delete(
        _uri(path),
        headers: await _buildHeaders(jsonBody: false, authToken: authToken),
      );
    });
  }

  Future<Map<String, dynamic>> postMultipart(
    String path, {
    required Map<String, String> fields,
    Map<String, File> files = const {},
    List<File> multiImages = const [],
    String multiImagesField = 'images[]',
  }) async {
    return _send(() async {
      final req = http.MultipartRequest('POST', _uri(path));
      req.headers.addAll(await _buildHeaders(jsonBody: false));
      req.fields.addAll(fields);

      for (final entry in files.entries) {
        req.files.add(await http.MultipartFile.fromPath(entry.key, entry.value.path));
      }
      for (final img in multiImages) {
        req.files.add(await http.MultipartFile.fromPath(multiImagesField, img.path));
      }

      final streamed = await req.send();
      return http.Response.fromStream(streamed);
    });
  }

  Map<String, dynamic> _decodeResponse(http.Response response) {
    Map<String, dynamic> decoded = <String, dynamic>{};
    if (response.body.isNotEmpty) {
      try {
        final raw = jsonDecode(response.body);
        if (raw is Map<String, dynamic>) {
          decoded = raw;
        } else {
          decoded = {'data': raw};
        }
      } catch (_) {
        decoded = {'message': response.body};
      }
    }

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return decoded;
    }

    String msg = (decoded['message'] ?? '').toString().trim();
    if (decoded['errors'] is Map<String, dynamic>) {
      final errors = decoded['errors'] as Map<String, dynamic>;
      for (final val in errors.values) {
        if (val is List && val.isNotEmpty) {
          msg = val.first.toString();
          break;
        }
      }
    }

    if (response.statusCode == 429 && msg.isEmpty) {
      msg = 'Too many requests. Please wait a moment before trying again.';
    }
    if (msg.isEmpty) {
      msg = 'Request failed with status ${response.statusCode}.';
    }

    throw ApiException(
      msg,
      statusCode: response.statusCode,
      retryAfterSeconds: int.tryParse(response.headers['retry-after'] ?? ''),
    );
  }
}
