import '../../config/app_config.dart';
import 'marketplace_models.dart';

/// Authenticated user profile returned by `/auth/login`, `/auth/me`, and registration endpoints.
class AppUser {
  const AppUser({
    required this.id,
    required this.name,
    required this.email,
    required this.phone,
    required this.primaryRole,
    required this.roles,
    this.status = 'active',
    this.address,
    this.city,
    this.state,
    this.pincode,
    this.dateOfBirth,
    this.walletBalance = 0.0,
    this.referralCode = '',
    this.vendorProfile,
  });

  final int id;
  final String name;
  final String email;
  final String phone;
  final String primaryRole;
  final List<String> roles;
  final String status;
  final String? address;
  final String? city;
  final String? state;
  final String? pincode;
  final String? dateOfBirth;
  final double walletBalance;
  final String referralCode;
  final VendorSummary? vendorProfile;

  bool get isVendor => primaryRole == 'vendor' || roles.contains('vendor');
  bool get isAdmin => primaryRole == 'super_admin' || roles.contains('super_admin');

  factory AppUser.fromJson(Map<String, dynamic> json) {
    final rawRoles = (json['roles'] as List<dynamic>?) ?? const [];
    return AppUser(
      id: parseInt(json['id']),
      name: (json['name'] ?? '').toString(),
      email: (json['email'] ?? '').toString(),
      phone: (json['phone'] ?? '').toString(),
      primaryRole: (json['primary_role'] ?? 'customer').toString(),
      roles: rawRoles.map((e) => e.toString()).toList(),
      status: (json['status'] ?? 'active').toString(),
      address: json['address']?.toString(),
      city: json['city']?.toString(),
      state: json['state']?.toString(),
      pincode: json['pincode']?.toString(),
      dateOfBirth: json['date_of_birth']?.toString(),
      walletBalance: parseDouble(json['wallet_balance']),
      referralCode: (json['referral_code'] ?? '').toString(),
      vendorProfile: json['vendor_profile'] is Map<String, dynamic>
          ? VendorSummary.fromJson(json['vendor_profile'] as Map<String, dynamic>)
          : null,
    );
  }
}

class VendorSummary {
  const VendorSummary({
    required this.id,
    required this.vendorCode,
    required this.businessName,
    required this.approvalStatus,
    required this.kycStatus,
    this.emailVerified = false,
    this.mobileVerified = false,
    this.rejectionReason,
    this.shop,
  });

  final int id;
  final String vendorCode;
  final String businessName;
  final String approvalStatus;
  final String kycStatus;
  final bool emailVerified;
  final bool mobileVerified;
  final String? rejectionReason;
  final ShopItem? shop;

  bool get isApproved => approvalStatus == 'approved';

  factory VendorSummary.fromJson(Map<String, dynamic> json) {
    return VendorSummary(
      id: parseInt(json['id']),
      vendorCode: (json['vendor_code'] ?? '').toString(),
      businessName: (json['business_name'] ?? '').toString(),
      approvalStatus: (json['approval_status'] ?? 'pending').toString(),
      kycStatus: (json['kyc_status'] ?? 'pending').toString(),
      emailVerified: parseBool(json['email_verified']),
      mobileVerified: parseBool(json['mobile_verified']),
      rejectionReason: json['rejection_reason']?.toString(),
      shop: json['shop'] is Map<String, dynamic>
          ? ShopItem.fromJson(json['shop'] as Map<String, dynamic>)
          : null,
    );
  }
}

class CustomerAddress {
  const CustomerAddress({
    required this.id,
    required this.label,
    required this.recipientName,
    required this.phone,
    required this.addressLine1,
    this.addressLine2,
    this.landmark,
    required this.city,
    required this.state,
    required this.pincode,
    this.isDefault = false,
  });

  final int id;
  final String label;
  final String recipientName;
  final String phone;
  final String addressLine1;
  final String? addressLine2;
  final String? landmark;
  final String city;
  final String state;
  final String pincode;
  final bool isDefault;

  factory CustomerAddress.fromJson(Map<String, dynamic> json) {
    return CustomerAddress(
      id: parseInt(json['id']),
      label: (json['label'] ?? 'Home').toString(),
      recipientName: (json['recipient_name'] ?? '').toString(),
      phone: (json['phone'] ?? '').toString(),
      addressLine1: (json['address_line_1'] ?? '').toString(),
      addressLine2: json['address_line_2']?.toString(),
      landmark: json['landmark']?.toString(),
      city: (json['city'] ?? '').toString(),
      state: (json['state'] ?? '').toString(),
      pincode: (json['pincode'] ?? '').toString(),
      isDefault: parseBool(json['is_default']),
    );
  }
}
