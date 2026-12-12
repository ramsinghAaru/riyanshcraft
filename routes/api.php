<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AdminSellerOutreachController;
use App\Http\Controllers\Api\V1\AdminSocialController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CrmController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\FirebasePushController;
use App\Http\Controllers\Api\V1\MarketplaceController;
use App\Http\Controllers\Api\V1\VendorDashboardController;
use App\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function (Request $request) {
        $dbOk = true;
        try {
            DB::select('SELECT 1');
        } catch (Throwable) {
            $dbOk = false;
        }

        return response()->json([
            'status' => $dbOk ? 'ok' : 'degraded',
            'app' => config('app.name', 'RIYANSH LIVING'),
            'host' => $request->getSchemeAndHttpHost(),
            'database' => $dbOk ? 'ok' : 'error',
            'timestamp_ist' => now('Asia/Kolkata')->toIso8601String(),
        ], $dbOk ? 200 : 503);
    })->middleware('throttle:api-public-browse');
    // Public Auth (strict brute-force & OTP rate limits)
    Route::post('/auth/signup/send-otp', [AuthController::class, 'sendSignupOtp'])->middleware('throttle:api-auth-otp');
    Route::post('/auth/signup/verify-otp', [AuthController::class, 'verifySignupOtp'])->middleware('throttle:api-auth-otp');
    Route::post('/auth/register/customer', [AuthController::class, 'registerCustomer'])->middleware('throttle:api-auth-otp');
    Route::post('/auth/register/vendor', [AuthController::class, 'registerVendor'])->middleware('throttle:api-auth-otp');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:api-auth-login');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:api-auth-otp');
    Route::post('/auth/forgot-password/verify-otp', [AuthController::class, 'verifyForgotPasswordOtp'])->middleware('throttle:api-auth-otp');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:api-auth-otp');

    // Public Marketplace & Storefronts (read/browse hit limit)
    Route::middleware('throttle:api-public-browse')->group(function () {
        Route::get('/push/firebase-config', [FirebasePushController::class, 'config']);
        Route::get('/marketplace/home', [MarketplaceController::class, 'home']);
        Route::get('/marketplace/categories', [MarketplaceController::class, 'categories']);
        Route::get('/marketplace/products', [MarketplaceController::class, 'products']);
        Route::get('/marketplace/products/{slug}', [MarketplaceController::class, 'productDetail']);
        Route::get('/marketplace/shops', [MarketplaceController::class, 'shopsList']);
        Route::get('/marketplace/events', [MarketplaceController::class, 'eventsList']);
        Route::get('/marketplace/events/{slug}', [MarketplaceController::class, 'eventDetail']);
        Route::get('/shops/{slug}', [MarketplaceController::class, 'shopDetail']);
        Route::get('/cms/pages', [MarketplaceController::class, 'cmsPages']);
        Route::get('/cms/pages/{slug}', [MarketplaceController::class, 'cmsPageDetail']);
        Route::get('/help-desk', [MarketplaceController::class, 'helpDeskInfo']);
    });

    // Public Interactive & Anti-Abuse Endpoints
    Route::middleware('throttle:api-public-action')->group(function () {
        Route::post('/help-desk/tickets', [MarketplaceController::class, 'submitWebHelpTicket']);
        Route::post('/coupons/validate', [MarketplaceController::class, 'validateCoupon']);
        Route::post('/marketplace/shipping-estimate', [MarketplaceController::class, 'shippingEstimate']);
        Route::post('/marketplace/guest-shipping-quotes', [MarketplaceController::class, 'guestShippingQuotes']);
        Route::post('/marketplace/cod-risk-check', [MarketplaceController::class, 'codRiskCheck']);
        Route::post('/marketplace/track-order', [MarketplaceController::class, 'trackOrder']);
        Route::post('/marketplace/newsletter', [MarketplaceController::class, 'subscribeNewsletter']);
        Route::post('/marketplace/products/{id}/view', [MarketplaceController::class, 'recordProductView']);
        Route::post('/marketplace/shops/{id}/view', [MarketplaceController::class, 'recordShopView']);
    });
    Route::post('/marketplace/cod-otp', [MarketplaceController::class, 'sendCodOtp'])->middleware('throttle:api-auth-otp');
    Route::post('/marketplace/guest-checkout', [MarketplaceController::class, 'guestCheckout'])->middleware('throttle:api-guest-checkout');

    // Cashfree, Courier & Brevo Webhooks (signature-verified + rate limited)
    Route::middleware('throttle:api-webhooks')->group(function () {
        Route::post('/webhooks/cashfree', [WebhookController::class, 'cashfree']);
        Route::post('/webhooks/courier', [WebhookController::class, 'courier']);
        Route::post('/webhooks/brevo', [WebhookController::class, 'brevo']);
    });

    // Admin Social Media OAuth browser redirect callbacks (verified via encrypted signed state payload)
    Route::get('/admin/social/oauth/{provider}/callback', [AdminSocialController::class, 'oauthCallback'])
        ->middleware('throttle:api-public-action');

    // Authenticated Routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::middleware('throttle:api-customer')->group(function () {
            Route::get('/auth/me', [AuthController::class, 'me']);
            Route::put('/auth/push-device', [FirebasePushController::class, 'registerDevice']);
            Route::delete('/auth/push-device', [FirebasePushController::class, 'unregisterDevice']);
            Route::get('/auth/sessions', [AuthController::class, 'sessions']);
            Route::post('/auth/logout', [AuthController::class, 'logout']);
            Route::post('/auth/logout-all', [AuthController::class, 'logoutAll']);
            Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
            Route::post('/auth/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:api-auth-otp');
            Route::post('/auth/delete-account', [AuthController::class, 'deleteAccount'])->middleware('throttle:api-auth-otp');
            Route::delete('/auth/account', [AuthController::class, 'deleteAccount'])->middleware('throttle:api-auth-otp');
            Route::post('/auth/verify-contact', [AuthController::class, 'verifyContact'])->middleware('throttle:api-auth-otp');

            // Shared secure KYC download (owner vendor or super_admin enforced inside controller)
            Route::get('/kyc-documents/{id}/download', [VendorDashboardController::class, 'downloadKycDocument']);
        });

        // Customer Routes
        Route::middleware(['role:customer,super_admin,vendor', 'throttle:api-customer'])->prefix('customer')->group(function () {
            Route::get('/cart', [CustomerController::class, 'getCart']);
            Route::post('/cart', [CustomerController::class, 'addToCart']);
            Route::post('/cart/bulk', [CustomerController::class, 'bulkAddToCart']);
            Route::patch('/cart/items/{id}', [CustomerController::class, 'updateCartItem']);
            Route::delete('/cart/items/{id}', [CustomerController::class, 'removeCartItem']);

            Route::get('/wishlist', [CustomerController::class, 'getWishlist']);
            Route::post('/wishlist/toggle', [CustomerController::class, 'toggleWishlist']);

            Route::get('/addresses', [CustomerController::class, 'addresses']);
            Route::post('/addresses', [CustomerController::class, 'storeAddress']);
            Route::delete('/addresses/{id}', [CustomerController::class, 'deleteAddress']);

            Route::post('/shipping-quotes', [CustomerController::class, 'shippingQuotes']);
            Route::get('/orders', [CustomerController::class, 'orders']);
            Route::get('/orders/{id}', [CustomerController::class, 'orderDetail']);
            Route::get('/orders/{id}/invoice', [CustomerController::class, 'orderInvoice']);

            Route::middleware('throttle:api-customer-sensitive')->group(function () {
                Route::post('/checkout', [CustomerController::class, 'checkout']);
                Route::post('/orders/verify-cashfree', [CustomerController::class, 'verifyOrderPaymentByCfOrder']);
                Route::post('/orders/{orderId}/retry-cashfree', [CustomerController::class, 'retryCashfreePayment']);
                Route::post('/orders/{orderId}/verify-payment', [CustomerController::class, 'verifyOrderPayment']);
                Route::post('/orders/{id}/reorder', [CustomerController::class, 'reorder']);
                Route::post('/orders/{id}/cancel', [CustomerController::class, 'cancelOrder']);
                Route::post('/orders/{vendorOrderId}/return-request', [CustomerController::class, 'requestReturn']);
                Route::post('/products/{productId}/reviews', [CustomerController::class, 'submitReview']);
                Route::post('/shops/{shopId}/like', [CustomerController::class, 'toggleShopLike']);
                Route::post('/shops/{shopId}/reviews', [CustomerController::class, 'submitShopReview']);
                Route::post('/support', [CustomerController::class, 'createSupportTicket']);
            });

            Route::get('/support', [CustomerController::class, 'supportTickets']);
            Route::get('/notifications', [CustomerController::class, 'notifications']);
            Route::post('/notifications/read', [CustomerController::class, 'markNotificationsRead']);
            Route::get('/wallet', [CustomerController::class, 'wallet']);
        });

        // Vendor Routes
        Route::middleware(['role:vendor', 'throttle:api-vendor'])->prefix('vendor')->group(function () {
            Route::get('/dashboard', [VendorDashboardController::class, 'overview']);
            Route::get('/analytics', [VendorDashboardController::class, 'analytics']);
            Route::post('/reviews/{id}/reply', [VendorDashboardController::class, 'replyToReview']);
            Route::put('/profile', [VendorDashboardController::class, 'updateProfile']);
            Route::get('/kyc', [VendorDashboardController::class, 'kycDocuments']);
            Route::post('/kyc', [VendorDashboardController::class, 'uploadKycDocument'])->middleware('throttle:api-vendor-heavy');

            Route::get('/notifications', [VendorDashboardController::class, 'notifications']);
            Route::post('/notifications/read', [VendorDashboardController::class, 'markNotificationsRead']);
            Route::get('/support', [CustomerController::class, 'supportTickets']);
            Route::post('/support', [CustomerController::class, 'createSupportTicket'])->middleware('throttle:api-customer-sensitive');

            // Shop, Products, Orders & Payouts (requires vendor approval)
            Route::middleware('vendor.approved')->group(function () {
                Route::get('/shop', [VendorDashboardController::class, 'getShop']);
                Route::post('/shop', [VendorDashboardController::class, 'updateShop']);
                Route::put('/shop/settings', [VendorDashboardController::class, 'updateShopSettings']);

                Route::get('/categories', [VendorDashboardController::class, 'categories']);
                Route::get('/inventory', [VendorDashboardController::class, 'inventory']);
                Route::patch('/inventory/{productId}', [VendorDashboardController::class, 'updateInventory']);
                Route::get('/products', [VendorDashboardController::class, 'products']);
                Route::get('/events', [VendorDashboardController::class, 'events']);
                Route::post('/events/{id}/join', [VendorDashboardController::class, 'joinEventProducts']);
                Route::delete('/events/{id}/products/{productId}', [VendorDashboardController::class, 'leaveEventProduct']);
                Route::get('/products/bulk-template', [VendorDashboardController::class, 'bulkTemplate']);
                Route::post('/products/prefilled-template', [VendorDashboardController::class, 'generatePrefilledBulkTemplate']);
                Route::get('/products/staged-images', [VendorDashboardController::class, 'listStagedProductImages']);
                Route::post('/products/stage-image', [VendorDashboardController::class, 'stageProductImages']);
                Route::post('/products/stage-images', [VendorDashboardController::class, 'stageProductImages']);
                Route::delete('/products/staged-images/{id}', [VendorDashboardController::class, 'deleteStagedProductImage']);
                Route::middleware('throttle:api-vendor-heavy')->group(function () {
                    Route::post('/products/bulk', [VendorDashboardController::class, 'bulkUploadProducts']);
                    Route::post('/products/bulk-action', [VendorDashboardController::class, 'bulkProductAction']);
                    Route::post('/orders/bulk-action', [VendorDashboardController::class, 'bulkOrderAction']);
                    Route::post('/orders/bulk-shipping-labels-pdf', [VendorDashboardController::class, 'bulkShippingLabelsPdf']);
                    Route::post('/orders/{vendorOrderId}/book-courier', [VendorDashboardController::class, 'bookCourier']);
                    Route::post('/payouts', [VendorDashboardController::class, 'requestPayout']);
                });

                Route::post('/products', [VendorDashboardController::class, 'storeProduct']);
                Route::post('/products/{id}', [VendorDashboardController::class, 'updateProduct']);
                Route::patch('/products/{id}/status', [VendorDashboardController::class, 'updateProductStatus']);
                Route::delete('/products/{productId}/images/{imageId}', [VendorDashboardController::class, 'deleteProductImage']);
                Route::delete('/products/{id}', [VendorDashboardController::class, 'deleteProduct']);

                Route::get('/orders', [VendorDashboardController::class, 'orders']);
                Route::get('/returns', [VendorDashboardController::class, 'returns']);
                Route::patch('/orders/{vendorOrderId}/status', [VendorDashboardController::class, 'updateOrderStatus']);
                Route::get('/orders/{vendorOrderId}/shipping-label', [VendorDashboardController::class, 'shippingLabel']);
                Route::post('/orders/bulk-shipping-labels', [VendorDashboardController::class, 'bulkShippingLabels']);
                Route::post('/orders/{vendorOrderId}/shipment', [VendorDashboardController::class, 'updateShipment']);

                Route::get('/customers', [VendorDashboardController::class, 'customers']);
                Route::get('/reports/sales', [VendorDashboardController::class, 'salesReport']);
                Route::get('/reports/gst-csv', [VendorDashboardController::class, 'exportGstCsv']);
                Route::get('/payouts', [VendorDashboardController::class, 'payouts']);

                // Vendor CRM (strictly isolated to own vendor_profile_id)
                Route::get('/crm/leads', [CrmController::class, 'index']);
                Route::get('/crm/export', [CrmController::class, 'exportCsv']);
                Route::post('/crm/leads', [CrmController::class, 'store']);
                Route::post('/crm/sync-customers', [CrmController::class, 'syncCustomers']);
                Route::get('/crm/leads/{id}', [CrmController::class, 'show']);
                Route::put('/crm/leads/{id}', [CrmController::class, 'update']);
                Route::delete('/crm/leads/{id}', [CrmController::class, 'destroy']);
                Route::post('/crm/leads/{id}/activities', [CrmController::class, 'addActivity']);
            });
        });

        // Super Admin Routes
        Route::middleware(['role:super_admin', 'throttle:api-admin'])->prefix('admin')->group(function () {
            Route::get('/dashboard', [AdminController::class, 'dashboard']);

            // Super Admin CRM
            Route::get('/crm/leads', [CrmController::class, 'index']);
            Route::get('/crm/export', [CrmController::class, 'exportCsv']);
            Route::post('/crm/leads', [CrmController::class, 'store']);
            Route::post('/crm/sync-customers', [CrmController::class, 'syncCustomers']);
            Route::get('/crm/leads/{id}', [CrmController::class, 'show']);
            Route::put('/crm/leads/{id}', [CrmController::class, 'update']);
            Route::delete('/crm/leads/{id}', [CrmController::class, 'destroy']);
            Route::post('/crm/leads/{id}/activities', [CrmController::class, 'addActivity']);

            Route::get('/vendors', [AdminController::class, 'vendors']);
            Route::post('/vendors/{id}/approve', [AdminController::class, 'approveVendor']);
            Route::post('/vendors/{id}/reject', [AdminController::class, 'rejectVendor']);
            Route::post('/kyc/{docId}/review', [AdminController::class, 'reviewKyc']);

            Route::get('/shops', [AdminController::class, 'shops']);
            Route::post('/shops/{id}/suspend', [AdminController::class, 'suspendShop']);
            Route::post('/shops/{id}/reactivate', [AdminController::class, 'reactivateShop']);

            Route::get('/reviews', [AdminController::class, 'reviews']);
            Route::post('/reviews/{id}/moderate', [AdminController::class, 'moderateReview']);
            Route::delete('/reviews/{id}', [AdminController::class, 'deleteReview']);

            Route::get('/payments', [AdminController::class, 'payments']);

            Route::get('/categories', [AdminController::class, 'categories']);
            Route::post('/categories', [AdminController::class, 'storeCategory']);
            Route::put('/categories/{id}', [AdminController::class, 'updateCategory']);
            Route::post('/categories/{id}', [AdminController::class, 'updateCategory']);
            Route::post('/categories/{id}/image', [AdminController::class, 'uploadCategoryImage']);
            Route::delete('/categories/{id}', [AdminController::class, 'deleteCategory']);

            Route::get('/products', [AdminController::class, 'products']);
            Route::post('/products/bulk-approve', [AdminController::class, 'bulkApproveProducts']);
            Route::post('/products/bulk-update', [AdminController::class, 'bulkUpdateProducts']);
            Route::post('/products/bulk-action', [AdminController::class, 'bulkProductAction']);
            Route::post('/products/{id}/approve', [AdminController::class, 'approveProduct']);
            Route::post('/products/{id}/reject', [AdminController::class, 'rejectProduct']);
            Route::post('/products/{id}', [AdminController::class, 'updateProduct']);
            Route::patch('/products/{id}/status', [AdminController::class, 'updateProductStatus']);

            Route::get('/orders', [AdminController::class, 'orders']);
            Route::get('/returns', [AdminController::class, 'returns']);
            Route::post('/orders/bulk-action', [AdminController::class, 'bulkOrderAction']);
            Route::post('/orders/{vendorOrderId}/shipment', [AdminController::class, 'updateOrderShipment']);
            Route::post('/orders/{vendorOrderId}/book-courier', [AdminController::class, 'bookOrderCourier']);
            Route::post('/orders/{vendorOrderId}/book-reverse-courier', [AdminController::class, 'bookOrderReversePickup']);
            Route::get('/customers', [AdminController::class, 'customers']);

            Route::get('/coupons', [AdminController::class, 'coupons']);
            Route::post('/coupons', [AdminController::class, 'storeCoupon']);
            Route::delete('/coupons/{id}', [AdminController::class, 'deleteCoupon']);

            Route::get('/events', [AdminController::class, 'events']);
            Route::post('/events', [AdminController::class, 'storeEvent']);
            Route::post('/events/{id}', [AdminController::class, 'updateEvent']);
            Route::delete('/events/{id}', [AdminController::class, 'deleteEvent']);

            Route::get('/cms', [AdminController::class, 'cmsBlocks']);
            Route::post('/cms', [AdminController::class, 'storeCmsBlock']);
            Route::post('/cms/{id}', [AdminController::class, 'updateCmsBlock']);
            Route::delete('/cms/{id}', [AdminController::class, 'deleteCmsBlock']);

            Route::get('/settings', [AdminController::class, 'settings']);
            Route::put('/settings', [AdminController::class, 'updateSettings']);
            Route::post('/brand-logo', [AdminController::class, 'uploadBrandLogo']);
            Route::get('/integration-settings', [AdminController::class, 'integrationSettings']);
            Route::get('/firebase-push', [FirebasePushController::class, 'settings']);
            Route::get('/storage-settings', [AdminController::class, 'storageSettings']);
            Route::get('/courier-settings', [AdminController::class, 'courierSettings']);
            Route::post('/courier-settings/quote', [AdminController::class, 'simulateCourierRate']);

            Route::get('/payouts', [AdminController::class, 'payouts']);
            Route::get('/support', [AdminController::class, 'supportTickets']);
            Route::post('/support/{id}/reply', [AdminController::class, 'replySupportTicket']);

            Route::get('/reports', [AdminController::class, 'reports']);
            Route::get('/reports/gst-csv', [AdminController::class, 'exportGstCsv']);
            Route::get('/audit-logs', [AdminController::class, 'auditLogs']);

            // Admin High-Impact / Sensitive Operations (tighter hit limits)
            Route::middleware('throttle:api-admin-sensitive')->group(function () {
                Route::post('/orders/{vendorOrderId}/mark-returned', [AdminController::class, 'markOrderReturned']);
                Route::post('/orders/{vendorOrderId}/mark-rto', [AdminController::class, 'markOrderReturned'])->name('admin.orders.mark-rto');
                Route::post('/orders/{vendorOrderId}/reject-return', [AdminController::class, 'rejectOrderReturn']);
                Route::put('/storage-settings', [AdminController::class, 'updateStorageSettings']);
                Route::post('/storage-settings/test', [AdminController::class, 'testStorageSettings']);
                Route::put('/integration-settings', [AdminController::class, 'updateIntegrationSettings']);
                Route::post('/integration-settings/test-cashfree', [AdminController::class, 'testCashfreeSettings']);
                Route::post('/integration-settings/test-smtp', [AdminController::class, 'testSmtpSettings']);
                Route::post('/firebase-push', [FirebasePushController::class, 'saveSettings']);
                Route::post('/firebase-push/test', [FirebasePushController::class, 'test']);
                Route::put('/courier-settings', [AdminController::class, 'updateCourierSettings']);
                Route::post('/courier-settings/test', [AdminController::class, 'testCourierSettings']);
                Route::post('/payouts/{id}/process', [AdminController::class, 'processPayout']);
                Route::post('/notifications/broadcast', [AdminController::class, 'broadcastNotification']);

                Route::put('/social/ai-settings', [AdminSocialController::class, 'updateAiSettings']);
                Route::post('/social/ai-settings/test', [AdminSocialController::class, 'testAiConnection']);
                Route::post('/social/accounts/{id}/refresh', [AdminSocialController::class, 'refreshAccount']);
                Route::delete('/social/accounts/{id}', [AdminSocialController::class, 'disconnectAccount']);
                Route::post('/social/ai/generate', [AdminSocialController::class, 'generateAiContent']);
                Route::post('/social/media', [AdminSocialController::class, 'saveMedia']);
                Route::delete('/social/media/{id}', [AdminSocialController::class, 'deleteMedia']);
                Route::post('/social/video/synthesize', [AdminSocialController::class, 'synthesizeVideo']);
                Route::post('/social/posts', [AdminSocialController::class, 'createOrPublishPost']);
                Route::post('/social/quick-share', [AdminSocialController::class, 'quickShare']);
            });

            // Super Admin Social Media Read Endpoints
            Route::get('/social/accounts', [AdminSocialController::class, 'accounts']);
            Route::get('/social/ai-settings', [AdminSocialController::class, 'getAiSettings']);
            Route::get('/social/oauth/{provider}/authorize', [AdminSocialController::class, 'oauthAuthorize']);
            Route::get('/social/products', [AdminSocialController::class, 'promotableProducts']);
            Route::get('/social/media', [AdminSocialController::class, 'mediaLibrary']);
            Route::get('/social/posts/history', [AdminSocialController::class, 'postHistory']);
            Route::get('/social/analytics', [AdminSocialController::class, 'analytics']);

            // Super Admin AI Seller Discovery & Brevo Vendor Invitation Outreach
            Route::prefix('outreach')->group(function () {
                Route::get('/dashboard', [AdminSellerOutreachController::class, 'dashboard']);
                Route::get('/discovery-sources', [AdminSellerOutreachController::class, 'discoverySources']);
                Route::middleware('throttle:api-seller-discovery')->group(function () {
                    Route::post('/discover', [AdminSellerOutreachController::class, 'discover']);
                    Route::post('/import-file', [AdminSellerOutreachController::class, 'importFile']);
                });

                Route::get('/leads', [AdminSellerOutreachController::class, 'leads']);
                Route::post('/leads', [AdminSellerOutreachController::class, 'storeLead']);
                Route::get('/leads/{id}', [AdminSellerOutreachController::class, 'showLead']);
                Route::put('/leads/{id}', [AdminSellerOutreachController::class, 'updateLead']);
                Route::delete('/leads/{id}', [AdminSellerOutreachController::class, 'deleteLead']);
                Route::post('/leads/{id}/verify-email', [AdminSellerOutreachController::class, 'verifyLeadEmail']);
                Route::post('/leads/bulk-verify', [AdminSellerOutreachController::class, 'bulkVerifyEmails']);
                Route::post('/leads/{leadId}/ai-generate', [AdminSellerOutreachController::class, 'generateAiEmail']);
                Route::post('/ai-generations/{id}/review', [AdminSellerOutreachController::class, 'reviewAiGeneration']);

                Route::get('/templates', [AdminSellerOutreachController::class, 'templates']);
                Route::post('/templates', [AdminSellerOutreachController::class, 'storeTemplate']);
                Route::put('/templates/{id}', [AdminSellerOutreachController::class, 'updateTemplate']);
                Route::get('/templates/{id}/preview', [AdminSellerOutreachController::class, 'previewTemplate']);

                Route::get('/campaigns', [AdminSellerOutreachController::class, 'campaigns']);
                Route::post('/campaigns', [AdminSellerOutreachController::class, 'storeCampaign']);

                Route::middleware('throttle:api-admin-sensitive')->group(function () {
                    Route::post('/campaigns/{id}/approve', [AdminSellerOutreachController::class, 'approveCampaign']);
                    Route::post('/campaigns/{id}/reject', [AdminSellerOutreachController::class, 'rejectCampaign']);
                    Route::post('/campaigns/{id}/dispatch', [AdminSellerOutreachController::class, 'dispatchCampaign']);
                    Route::put('/settings', [AdminSellerOutreachController::class, 'updateSettings']);
                    Route::post('/settings/test-gemini', [AdminSellerOutreachController::class, 'testGeminiConnection']);
                });

                Route::get('/logs', [AdminSellerOutreachController::class, 'logs']);
                Route::get('/unsubscribes', [AdminSellerOutreachController::class, 'unsubscribes']);
                Route::post('/unsubscribes', [AdminSellerOutreachController::class, 'addUnsubscribe']);
                Route::delete('/unsubscribes/{id}', [AdminSellerOutreachController::class, 'removeUnsubscribe']);
                Route::get('/analytics', [AdminSellerOutreachController::class, 'conversionAnalytics']);
                Route::get('/settings', [AdminSellerOutreachController::class, 'settings']);
            });
        });
    });
});
