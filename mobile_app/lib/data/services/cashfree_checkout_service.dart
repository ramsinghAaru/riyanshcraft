import 'dart:async';

import 'package:flutter_cashfree_pg_sdk/api/cferrorresponse/cferrorresponse.dart';
import 'package:flutter_cashfree_pg_sdk/api/cfpayment/cfwebcheckoutpayment.dart';
import 'package:flutter_cashfree_pg_sdk/api/cfpaymentgateway/cfpaymentgatewayservice.dart';
import 'package:flutter_cashfree_pg_sdk/api/cfsession/cfsession.dart';
import 'package:flutter_cashfree_pg_sdk/api/cftheme/cftheme.dart';
import 'package:flutter_cashfree_pg_sdk/utils/cfenums.dart';

class CashfreeCheckoutService {
  Future<String> startWebCheckout({
    required String cashfreeOrderId,
    required String paymentSessionId,
    String environment = 'sandbox',
  }) async {
    final completer = Completer<String>();
    final service = CFPaymentGatewayService();

    service.setCallback(
      (String verifiedOrderId) {
        if (!completer.isCompleted) {
          completer.complete(verifiedOrderId);
        }
      },
      (CFErrorResponse errorResponse, String orderId) {
        if (!completer.isCompleted) {
          final msg = errorResponse.getMessage();
          completer.completeError(
            Exception(
              (msg != null && msg.trim().isNotEmpty)
                  ? msg
                  : 'Cashfree payment was cancelled or failed.',
            ),
          );
        }
      },
    );

    final cfEnv = environment.toLowerCase() == 'production'
        ? CFEnvironment.PRODUCTION
        : CFEnvironment.SANDBOX;

    final session = CFSessionBuilder()
        .setEnvironment(cfEnv)
        .setOrderId(cashfreeOrderId)
        .setPaymentSessionId(paymentSessionId)
        .build();

    final theme = CFThemeBuilder()
        .setNavigationBarBackgroundColorColor('#10271D')
        .setNavigationBarTextColor('#FCF9F8')
        .setButtonBackgroundColor('#10271D')
        .setButtonTextColor('#FFFFFF')
        .setBackgroundColor('#FCF9F8')
        .setPrimaryTextColor('#1B1C1C')
        .setSecondaryTextColor('#424844')
        .build();

    final webCheckout = CFWebCheckoutPaymentBuilder()
        .setSession(session)
        .setTheme(theme)
        .build();

    service.doPayment(webCheckout);
    return completer.future;
  }
}
