import 'package:flutter_test/flutter_test.dart';
import 'package:riyansh_living_app/domain/models/marketplace_models.dart';
import 'package:riyansh_living_app/domain/models/vendor_models.dart';

void main() {
  group('VendorPricingPreview', () {
    test('uses Sale Price as Platform Sale Price and deducts shipping ₹70 + commission for Bank Transfer', () {
      const platform = PlatformConfig(
        includeShippingInWebsitePrice: true,
        standardShippingFee: 70.0,
        platformCommissionPercent: 10.0,
        returnFixedPayoutDeduction: 157.0,
        maxVendorProductWeightKg: 6.0,
      );

      final validPreview = VendorPricingPreview.calculate(
        regularMrp: 900.0,
        salePrice: 500.0,
        platform: platform,
      );

      expect(validPreview.sellerPrice, 500.0);
      expect(validPreview.platformAddon, 120.0);
      expect(validPreview.websiteSalePrice, 500.0);
      expect(validPreview.exceedsMrp, isFalse);
      expect(validPreview.bankTransferAmount, 380.0);
      expect(validPreview.fixedReturnDeduction, 157.0);

      final exceedingPreview = VendorPricingPreview.calculate(
        regularMrp: 600.0,
        salePrice: 650.0,
        platform: platform,
      );
      expect(exceedingPreview.exceedsMrp, isTrue);
    });

    test('enforces 6 kg (6000 g) max vendor weight limit', () {
      expect(VendorPricingPreview.isWeightWithinLimit(weightGrams: 500), isTrue);
      expect(VendorPricingPreview.isWeightWithinLimit(weightGrams: 6000), isTrue);
      expect(VendorPricingPreview.isWeightWithinLimit(weightGrams: 6001), isFalse);
      expect(VendorPricingPreview.isWeightWithinLimit(weightGrams: 0), isFalse);
    });
  });
}
