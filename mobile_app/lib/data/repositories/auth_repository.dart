import 'dart:io';

import '../../domain/models/app_user.dart';
import '../services/api_client.dart';
import '../services/token_storage_service.dart';

class AuthRepository {
  AuthRepository({
    required ApiClient apiClient,
    required TokenStorageService tokenStorage,
  })  : _api = apiClient,
        _tokenStorage = tokenStorage;

  final ApiClient _api;
  final TokenStorageService _tokenStorage;

  Future<AppUser?> restoreSession() async {
    final token = await _tokenStorage.readToken();
    if (token == null) return null;
    try {
      final json = await _api.get('/auth/me');
      if (json['user'] is Map<String, dynamic>) {
        return AppUser.fromJson(json['user'] as Map<String, dynamic>);
      }
      return null;
    } catch (_) {
      await _tokenStorage.clearToken();
      return null;
    }
  }

  Future<AppUser> login({
    required String identifier,
    required String password,
  }) async {
    final json = await _api.post('/auth/login', body: {
      'email': identifier.trim(),
      'password': password,
    });
    final token = (json['token'] ?? '').toString();
    if (token.isNotEmpty) {
      await _tokenStorage.saveToken(token);
    }
    return AppUser.fromJson(json['user'] as Map<String, dynamic>);
  }

  Future<({String message, String? devOtp})> sendSignupOtp({
    required String email,
    String? phone,
    String? name,
    String purpose = 'customer_signup',
  }) async {
    final json = await _api.post('/auth/signup/send-otp', body: {
      'email': email.trim(),
      if (phone != null && phone.trim().isNotEmpty) 'phone': phone.trim(),
      if (name != null && name.trim().isNotEmpty) 'name': name.trim(),
      'purpose': purpose,
    });
    return (
      message: (json['message'] ?? '6-digit Email OTP sent to your email.').toString(),
      devOtp: json['dev_otp']?.toString(),
    );
  }

  Future<({String message, String? verificationToken})> verifySignupOtp({
    required String email,
    required String otp,
    String purpose = 'customer_signup',
  }) async {
    final json = await _api.post('/auth/signup/verify-otp', body: {
      'email': email.trim(),
      'otp': otp.trim(),
      'purpose': purpose,
    });
    return (
      message: (json['message'] ?? 'Email OTP verified!').toString(),
      verificationToken: json['verification_token']?.toString(),
    );
  }

  Future<AppUser> registerCustomer({
    required String name,
    required String email,
    required String phone,
    required String dateOfBirth,
    required String password,
    required String passwordConfirmation,
    required bool acceptTerms,
    String? emailOtp,
    String? emailOtpToken,
    String? addressLine1,
    String? addressLine2,
    String? city,
    String? state,
    String? pincode,
    String? referralCode,
  }) async {
    final json = await _api.post('/auth/register/customer', body: {
      'name': name.trim(),
      'email': email.trim(),
      'phone': phone.trim(),
      'date_of_birth': dateOfBirth,
      'password': password,
      'password_confirmation': passwordConfirmation,
      'accept_terms': acceptTerms ? '1' : '',
      if (emailOtp != null && emailOtp.trim().isNotEmpty) 'email_otp': emailOtp.trim(),
      if (emailOtpToken != null && emailOtpToken.trim().isNotEmpty) 'email_otp_token': emailOtpToken.trim(),
      if (addressLine1 != null && addressLine1.trim().isNotEmpty) 'address_line_1': addressLine1.trim(),
      if (addressLine2 != null && addressLine2.trim().isNotEmpty) 'address_line_2': addressLine2.trim(),
      if (city != null && city.trim().isNotEmpty) 'city': city.trim(),
      if (state != null && state.trim().isNotEmpty) 'state': state.trim(),
      if (pincode != null && pincode.trim().isNotEmpty) 'pincode': pincode.trim(),
      if (referralCode != null && referralCode.trim().isNotEmpty) 'referral_code': referralCode.trim().toUpperCase(),
    });
    final token = (json['token'] ?? '').toString();
    if (token.isNotEmpty) {
      await _tokenStorage.saveToken(token);
    }
    return AppUser.fromJson(json['user'] as Map<String, dynamic>);
  }

  Future<AppUser> registerVendor({
    required String fullName,
    required String businessName,
    required String email,
    required String mobileNumber,
    required String dateOfBirth,
    required String password,
    required String passwordConfirmation,
    required String businessAddress,
    required String city,
    required String state,
    required String pincode,
    required String businessType,
    required bool acceptTerms,
    String? emailOtp,
    String? emailOtpToken,
    String? gstin,
    String? panNumber,
    String? kycDocumentType,
    File? businessLogo,
    File? kycDocument,
  }) async {
    final files = <String, File>{};
    if (businessLogo != null) files['business_logo'] = businessLogo;
    if (kycDocument != null) files['kyc_document'] = kycDocument;

    final json = await _api.postMultipart(
      '/auth/register/vendor',
      fields: {
        'full_name': fullName.trim(),
        'business_name': businessName.trim(),
        'email': email.trim(),
        'mobile_number': mobileNumber.trim(),
        'date_of_birth': dateOfBirth,
        'password': password,
        'password_confirmation': passwordConfirmation,
        'business_address': businessAddress.trim(),
        'city': city.trim(),
        'state': state.trim(),
        'pincode': pincode.trim(),
        'business_type': businessType,
        'accept_terms': acceptTerms ? '1' : '',
        if (emailOtp != null && emailOtp.trim().isNotEmpty) 'email_otp': emailOtp.trim(),
        if (emailOtpToken != null && emailOtpToken.trim().isNotEmpty) 'email_otp_token': emailOtpToken.trim(),
        if (gstin != null && gstin.trim().isNotEmpty) 'gstin': gstin.trim().toUpperCase(),
        if (panNumber != null && panNumber.trim().isNotEmpty) 'pan_number': panNumber.trim().toUpperCase(),
        if (kycDocumentType != null && kycDocumentType.isNotEmpty) 'kyc_document_type': kycDocumentType,
      },
      files: files,
    );

    final token = (json['token'] ?? '').toString();
    if (token.isNotEmpty) {
      await _tokenStorage.saveToken(token);
    }
    return AppUser.fromJson(json['user'] as Map<String, dynamic>);
  }

  Future<AppUser> verifyVendorContact(String code) async {
    final json = await _api.post('/auth/verify-contact', body: {'code': code.trim()});
    return AppUser.fromJson(json['user'] as Map<String, dynamic>);
  }

  Future<({String message, String? devResetCode})> forgotPassword(String identifier) async {
    final json = await _api.post('/auth/forgot-password', body: {'identifier': identifier.trim()});
    return (
      message: (json['message'] ?? '6-digit Email OTP sent if account matches.').toString(),
      devResetCode: json['dev_reset_code']?.toString(),
    );
  }

  Future<String> verifyForgotPasswordOtp({
    required String identifier,
    required String token,
  }) async {
    final json = await _api.post('/auth/forgot-password/verify-otp', body: {
      'identifier': identifier.trim(),
      'token': token.trim(),
    });
    return (json['message'] ?? 'Email OTP verified!').toString();
  }

  Future<String> resetPassword({
    required String identifier,
    required String token,
    required String password,
    required String passwordConfirmation,
  }) async {
    final json = await _api.post('/auth/reset-password', body: {
      'identifier': identifier.trim(),
      'token': token.trim(),
      'password': password,
      'password_confirmation': passwordConfirmation,
    });
    return (json['message'] ?? 'Password updated.').toString();
  }

  Future<String> changePassword({
    required String currentPassword,
    required String password,
    required String passwordConfirmation,
  }) async {
    final json = await _api.post('/auth/change-password', body: {
      'current_password': currentPassword,
      'password': password,
      'password_confirmation': passwordConfirmation,
    });
    return (json['message'] ?? 'Password updated cleanly.').toString();
  }

  Future<AppUser> updateProfile({
    required String name,
    required String phone,
    String? city,
    String? state,
    String? pincode,
  }) async {
    final json = await _api.put('/auth/profile', body: {
      'name': name.trim(),
      'phone': phone.trim(),
      if (city != null && city.trim().isNotEmpty) 'city': city.trim(),
      if (state != null && state.trim().isNotEmpty) 'state': state.trim(),
      if (pincode != null && pincode.trim().isNotEmpty) 'pincode': pincode.trim(),
    });
    return AppUser.fromJson(json['user'] as Map<String, dynamic>);
  }

  Future<String> deleteAccount({
    required String currentPassword,
    String? reason,
  }) async {
    final json = await _api.post('/auth/delete-account', body: {
      'current_password': currentPassword,
      if (reason != null && reason.trim().isNotEmpty) 'reason': reason.trim(),
    });
    await _tokenStorage.clearToken();
    return (json['message'] ?? 'Account and profile deleted cleanly.').toString();
  }

  Future<void> logout({bool allDevices = false}) async {
    try {
      await _api.post(allDevices ? '/auth/logout-all' : '/auth/logout');
    } catch (_) {
      // Clear local token regardless of network status
    } finally {
      await _tokenStorage.clearToken();
    }
  }
}
