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

  Future<Map<String, String>> _buildHeaders({bool jsonBody = true}) async {
    final token = await _tokenStorage.readToken();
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

  Future<Map<String, dynamic>> get(
    String path, {
    Map<String, String>? query,
  }) async {
    final response = await _http.get(
      _uri(path, query),
      headers: await _buildHeaders(jsonBody: false),
    );
    return _decodeResponse(response);
  }

  Future<Map<String, dynamic>> post(
    String path, {
    Map<String, dynamic>? body,
  }) async {
    final response = await _http.post(
      _uri(path),
      headers: await _buildHeaders(),
      body: jsonEncode(body ?? const <String, dynamic>{}),
    );
    return _decodeResponse(response);
  }

  Future<Map<String, dynamic>> put(
    String path, {
    Map<String, dynamic>? body,
  }) async {
    final response = await _http.put(
      _uri(path),
      headers: await _buildHeaders(),
      body: jsonEncode(body ?? const <String, dynamic>{}),
    );
    return _decodeResponse(response);
  }

  Future<Map<String, dynamic>> patch(
    String path, {
    Map<String, dynamic>? body,
  }) async {
    final response = await _http.patch(
      _uri(path),
      headers: await _buildHeaders(),
      body: jsonEncode(body ?? const <String, dynamic>{}),
    );
    return _decodeResponse(response);
  }

  Future<Map<String, dynamic>> delete(String path) async {
    final response = await _http.delete(
      _uri(path),
      headers: await _buildHeaders(jsonBody: false),
    );
    return _decodeResponse(response);
  }

  Future<Map<String, dynamic>> postMultipart(
    String path, {
    required Map<String, String> fields,
    Map<String, File> files = const {},
    List<File> multiImages = const [],
    String multiImagesField = 'images[]',
  }) async {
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
    final response = await http.Response.fromStream(streamed);
    return _decodeResponse(response);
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
