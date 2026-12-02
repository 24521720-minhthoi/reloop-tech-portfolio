<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AdminWorkspaceController;
use App\Http\Controllers\Api\InspectionChatController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\DisputeController;
use App\Http\Controllers\Api\WalletController;
use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BuyerController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\InspectorController;
use App\Http\Controllers\Api\OrderReturnController;
use App\Http\Controllers\Api\OrderCancellationController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\TradeInOperationsController;
use App\Http\Controllers\Api\TradeInRequestController;
use App\Http\Controllers\Api\TradeInQuoteController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| API Routes - ReLoop Tech Circular E-commerce
|--------------------------------------------------------------------------
*/

// ==========================================
// 1. PUBLIC & AUTHENTICATION ROUTES
// ==========================================
Route::get('/health', \App\Http\Controllers\Api\HealthController::class)->middleware('throttle:60,1,health:');
Route::middleware(['auth:sanctum', 'role:BUYER'])->prefix('buyer')->group(function () {
    Route::get('/addresses', [\App\Http\Controllers\Api\AccountController::class, 'addresses']);
    Route::post('/addresses', [\App\Http\Controllers\Api\AccountController::class, 'saveAddress']);
    Route::put('/addresses/{id}', [\App\Http\Controllers\Api\AccountController::class, 'saveAddress'])->whereUuid('id');
    Route::delete('/addresses/{id}', [\App\Http\Controllers\Api\AccountController::class, 'deleteAddress'])->whereUuid('id');
    Route::get('/wishlist', [\App\Http\Controllers\Api\AccountController::class, 'wishlist']);
    Route::put('/wishlist/{id}', [\App\Http\Controllers\Api\AccountController::class, 'saveWishlist'])->whereUuid('id');
    Route::delete('/wishlist/{id}', [\App\Http\Controllers\Api\AccountController::class, 'deleteWishlist'])->whereUuid('id');
});
Route::get('/catalog/listings', [CatalogController::class, 'index']);
Route::get('/catalog/listings/{listingId}', [CatalogController::class, 'show'])->whereUuid('listingId');
Route::get('/catalog/models', [CatalogController::class, 'models']);
Route::get('/catalog/grading', [CatalogController::class, 'grading']);
Route::get('/store/settings', [AdminWorkspaceController::class, 'settings']);
Route::get('/checkout/options', [\App\Http\Controllers\Api\CheckoutController::class, 'options']);
Route::get('/shipping/options',[\App\Http\Controllers\Api\CarrierShippingController::class,'options']);
Route::get('/trade-in-shipping/{id}',[\App\Http\Controllers\Api\TradeInCarrierController::class,'show'])->whereUuid('id')->middleware('auth:sanctum');
Route::put('/trade-in-shipping/{id}/address',[\App\Http\Controllers\Api\TradeInCarrierController::class,'address'])->whereUuid('id')->middleware(['auth:sanctum','role:BUYER']);
Route::post('/trade-in-shipping/{id}/quote',[\App\Http\Controllers\Api\TradeInCarrierController::class,'quote'])->whereUuid('id')->middleware(['auth:sanctum','role:ADMIN','throttle:15,1,c2b-shipping-quote:']);
Route::post('/trade-in-shipping/{id}/shipment',[\App\Http\Controllers\Api\TradeInCarrierController::class,'create'])->whereUuid('id')->middleware(['auth:sanctum','role:ADMIN','throttle:5,1,c2b-shipping-create:']);
Route::get('/webhooks/shipping/ghn-staging',[\App\Http\Controllers\Api\CarrierShippingController::class,'ghnHealth']);
Route::post('/webhooks/shipping/ghn-staging',[\App\Http\Controllers\Api\CarrierShippingController::class,'ghnWebhook'])->middleware('throttle:60,1,ghn-webhook:');
Route::get('/buyer/shipping/addresses',[\App\Http\Controllers\Api\CarrierShippingController::class,'addresses'])->middleware(['auth:sanctum','role:BUYER','throttle:60,1,ghn-address:']);
Route::post('/shipping/shipments/{id}/label-url',[\App\Http\Controllers\Api\CarrierShippingController::class,'labelUrl'])->whereUuid('id')->middleware(['auth:sanctum','throttle:10,1,ghn-label:']);
Route::post('/webhooks/shipping/ghtk-staging',[\App\Http\Controllers\Api\CarrierShippingController::class,'webhook'])->middleware('throttle:60,1,carrier-webhook:');
Route::post('/buyer/shipping/quotes',[\App\Http\Controllers\Api\CarrierShippingController::class,'quote'])->middleware(['auth:sanctum','role:BUYER','throttle:15,1,carrier-quote:']);
Route::get('/buyer/orders/{id}/shipment',[\App\Http\Controllers\Api\CarrierShippingController::class,'order'])->whereUuid('id')->middleware(['auth:sanctum','role:BUYER']);
Route::get('/shipping/shipments/{id}/label',[\App\Http\Controllers\Api\CarrierShippingController::class,'label'])->whereUuid('id')->middleware('auth:sanctum');
Route::middleware(['auth:sanctum','role:ADMIN'])->group(function(){
    Route::post('/admin/shipping/check',[\App\Http\Controllers\Api\CarrierShippingController::class,'check'])->middleware('throttle:5,1,carrier-check:');
    Route::get('/admin/orders/{id}/shipment',[\App\Http\Controllers\Api\CarrierShippingController::class,'order'])->whereUuid('id');
    Route::post('/admin/orders/{id}/shipment',[\App\Http\Controllers\Api\CarrierShippingController::class,'create'])->whereUuid('id')->middleware('throttle:5,1,carrier-create:');
    Route::post('/admin/shipments/{id}/sync',[\App\Http\Controllers\Api\CarrierShippingController::class,'sync'])->whereUuid('id')->middleware('throttle:10,1,carrier-sync:');
    Route::post('/admin/shipments/{id}/cancel',[\App\Http\Controllers\Api\CarrierShippingController::class,'cancel'])->whereUuid('id');
    Route::post('/admin/shipments/{id}/simulate',[\App\Http\Controllers\Api\CarrierShippingController::class,'simulate'])->whereUuid('id');
});
Route::get('/advice/articles', [\App\Http\Controllers\Api\DiscoveryController::class, 'articles']);
Route::prefix('assistant')->group(function () {
    Route::get('/config',[\App\Http\Controllers\Api\AssistantChatController::class,'config']);
    Route::post('/threads',[\App\Http\Controllers\Api\AssistantChatController::class,'create'])->middleware('throttle:10,60,assistant-create:');
    Route::get('/records',[\App\Http\Controllers\Api\AssistantChatController::class,'records'])->middleware('auth:sanctum');
    Route::get('/threads/{id}',[\App\Http\Controllers\Api\AssistantChatController::class,'show'])->whereUuid('id');
    Route::delete('/threads/{id}',[\App\Http\Controllers\Api\AssistantChatController::class,'destroy'])->whereUuid('id');
    Route::post('/threads/{id}/messages',[\App\Http\Controllers\Api\AssistantChatController::class,'send'])->whereUuid('id')->middleware('throttle:20,1,assistant-send:');
    Route::post('/threads/{id}/messages/{message}/feedback',[\App\Http\Controllers\Api\AssistantChatController::class,'feedback'])->whereUuid('id')->whereNumber('message')->middleware('throttle:30,1,assistant-feedback:');
    Route::post('/threads/{id}/handoff',[\App\Http\Controllers\Api\AssistantChatController::class,'handoff'])->whereUuid('id')->middleware(['auth:sanctum','role:BUYER','throttle:5,1,assistant-handoff:']);
    Route::post('/threads/{id}/claim',[\App\Http\Controllers\Api\AssistantChatController::class,'claim'])->whereUuid('id')->middleware(['auth:sanctum','role:BUYER']);
});
Route::get('/admin/assistant',[\App\Http\Controllers\Api\AssistantChatController::class,'admin'])->middleware(['auth:sanctum','role:ADMIN']);
Route::post('/advice/articles/{slug}/view',[\App\Http\Controllers\Api\JournalController::class,'view'])->middleware('throttle:60,1,journal-view:');
Route::post('/newsletter/subscribe',[\App\Http\Controllers\Api\JournalController::class,'subscribe'])->middleware('throttle:5,1,journal-subscribe:');
Route::post('/newsletter/confirm',[\App\Http\Controllers\Api\JournalController::class,'confirm'])->middleware('throttle:15,1,journal-confirm:');
Route::post('/newsletter/unsubscribe',[\App\Http\Controllers\Api\JournalController::class,'unsubscribe'])->middleware('throttle:15,1,journal-unsubscribe:');
Route::get('/admin/newsletter',[\App\Http\Controllers\Api\JournalController::class,'subscribers'])->middleware(['auth:sanctum','role:ADMIN']);
Route::get('/advice/articles/{slug}', [\App\Http\Controllers\Api\DiscoveryController::class, 'article']);
Route::post('/catalog/listings/{id}/assistant', [\App\Http\Controllers\Api\DiscoveryController::class, 'assistant'])->whereUuid('id')->middleware('throttle:20,1,public-assistant:');
Route::middleware(['auth:sanctum','role:BUYER'])->prefix('buyer')->group(function () {
    Route::get('/learning', [\App\Http\Controllers\Api\LearningController::class,'index']);
    Route::post('/learning/start', [\App\Http\Controllers\Api\LearningController::class,'start'])->middleware('throttle:10,1,quiz-start:');
    Route::post('/learning/{id}/submit', [\App\Http\Controllers\Api\LearningController::class,'submit'])->whereUuid('id')->middleware('throttle:10,1,quiz-submit:');
    Route::post('/learning/{id}/spin', [\App\Http\Controllers\Api\LearningController::class,'spin'])->whereUuid('id')->middleware('throttle:10,1,quiz-spin:');
    Route::post('/learning/rewards/{id}/redeem', [\App\Http\Controllers\Api\LearningController::class,'redeem'])->whereUuid('id')->middleware('throttle:10,1,quiz-redeem:');
    Route::post('/advice/conversations', [\App\Http\Controllers\Api\DiscoveryController::class,'start'])->middleware('throttle:10,1,advice-start:');
});
Route::middleware(['auth:sanctum','role:BUYER,ADMIN,INSPECTOR'])->prefix('advice')->group(function () {
    Route::get('/conversations', [\App\Http\Controllers\Api\DiscoveryController::class,'conversations']);
    Route::get('/conversations/{id}', [\App\Http\Controllers\Api\DiscoveryController::class,'messages'])->whereUuid('id');
    Route::post('/conversations/{id}/messages', [\App\Http\Controllers\Api\DiscoveryController::class,'send'])->whereUuid('id')->middleware('throttle:30,1,advice-message:');
    Route::post('/conversations/{id}/close', [\App\Http\Controllers\Api\DiscoveryController::class,'close'])->whereUuid('id')->middleware('role:ADMIN,INSPECTOR');
});
Route::middleware(['auth:sanctum','role:ADMIN'])->prefix('admin')->group(function () {
    Route::get('/articles', [\App\Http\Controllers\Api\DiscoveryController::class,'articles']);
    Route::post('/articles', [\App\Http\Controllers\Api\DiscoveryController::class,'saveArticle']);
    Route::put('/articles/{id}', [\App\Http\Controllers\Api\DiscoveryController::class,'saveArticle'])->whereUuid('id');
});
Route::get('/reviews/listing/{listing}', [ReviewController::class, 'publicIndex'])->whereUuid('listing');
Route::get('/reviews/highlights', [ReviewController::class, 'highlights']);
Route::get('/reviews/showcase', [ReviewController::class, 'showcase']);
Route::get('/reviews/{id}/media/{index}', [ReviewController::class, 'media'])->whereUuid('id')->whereNumber('index');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/trade-in-quotes/{id}', [TradeInQuoteController::class, 'show'])->whereUuid('id');
    Route::post('/broadcasting/auth', fn (\Illuminate\Http\Request $request) => Broadcast::auth($request))->middleware('throttle:120,1,socket-auth:');
    Route::get('/realtime/config', fn () => response()->json(['success' => true, 'data' => ['key' => config('broadcasting.connections.reverb.key'), 'host' => env('REVERB_PUBLIC_HOST'), 'port' => (int) env('REVERB_PUBLIC_PORT', 8085), 'tls' => env('REVERB_PUBLIC_SCHEME', 'http') === 'https'], 'message' => 'OK', 'errors' => null]));
    Route::get('/inspection-chat/{id}', [InspectionChatController::class, 'index']);
    Route::post('/inspection-chat/{id}/messages', [InspectionChatController::class, 'send'])->middleware('throttle:30,1,support-message:');
    Route::post('/inspection-chat/{id}/heartbeat', [InspectionChatController::class, 'heartbeat'])->middleware('throttle:90,1,chat-presence:');
    Route::get('/inspection-chat/{id}/messages/{message}/files/{index}', [InspectionChatController::class, 'file'])->whereNumber(['message', 'index']);
    Route::get('/inspection-chat/{id}/evidence', [InspectionChatController::class, 'evidence']);
    Route::post('/inspection-chat/{id}/evidence', [InspectionChatController::class, 'addEvidence'])->middleware(['role:ADMIN,INSPECTOR', 'throttle:20,1,inspection-proof:']);
    Route::get('/inspection-chat/{id}/evidence/{media}/files/{index}', [InspectionChatController::class, 'evidenceFile'])->whereNumber(['media', 'index']);
    Route::get('/disputes/{id}', [DisputeController::class, 'show'])->whereUuid('id');
    Route::get('/disputes/{id}/messages', [DisputeController::class, 'messages'])->whereUuid('id');
    Route::post('/disputes/{id}/messages', [DisputeController::class, 'send'])->middleware('throttle:30,1,support-message:')->whereUuid('id');
    Route::get('/disputes/{id}/evidence/{index}', [DisputeController::class, 'file'])->whereNumber('index');
    Route::get('/disputes/{id}/messages/{message}/files/{index}', [DisputeController::class, 'messageFile'])->whereNumber(['message', 'index']);
    Route::get('/disputes/{id}/inspection-evidence/{media}/files/{index}', [DisputeController::class, 'inspectionFile'])->whereNumber(['media', 'index']);
});
Route::middleware(['auth:sanctum', 'role:BUYER'])->prefix('buyer')->group(function () {
    Route::get('/orders/{id}', [\App\Http\Controllers\Api\CheckoutController::class, 'show'])->whereUuid('id');
    Route::post('/orders/{id}/email', [\App\Http\Controllers\Api\CheckoutController::class, 'email'])->whereUuid('id')->middleware('throttle:3,1,order-email:');
    Route::post('/checkout/benefits', [\App\Http\Controllers\Api\CheckoutController::class, 'benefits']);
    Route::get('/payout-banks', [\App\Http\Controllers\Api\TradeInPayoutController::class,'banks']);
    Route::get('/trade-in/{id}/payout', [\App\Http\Controllers\Api\TradeInPayoutController::class,'show'])->whereUuid('id');
    Route::put('/trade-in/{id}/payout-details', [\App\Http\Controllers\Api\TradeInPayoutController::class,'save'])->whereUuid('id');
    Route::post('/orders/{id}/sandbox-payment', [\App\Http\Controllers\Api\CheckoutController::class, 'sandbox'])->whereUuid('id')->middleware('throttle:10,1,sandbox-payment:');
    Route::post('/orders/{id}/cancel', [OrderCancellationController::class, 'store'])->whereUuid('id')->middleware('throttle:10,1,order-cancel:');
    Route::get('/reviews', [ReviewController::class, 'mine']);
    Route::post('/reviews', [ReviewController::class, 'store'])->middleware('throttle:10,1,review-create:');
    Route::get('/disputes', [DisputeController::class, 'mine']);
    Route::get('/disputes/choices', [DisputeController::class, 'choices']);
    Route::post('/disputes', [DisputeController::class, 'store'])->middleware('throttle:10,1,case-create:');
    Route::get('/wallet', [WalletController::class, 'index']);
    Route::post('/wallet/redeem', [WalletController::class, 'redeem'])->middleware('throttle:10,1,voucher-redeem:');
});
Route::middleware(['auth:sanctum', 'role:ADMIN'])->prefix('admin')->group(function () {
    Route::get('/payments/sepay', [\App\Http\Controllers\Api\SepayAdminController::class, 'index']);
    Route::get('/payouts/{id}', [\App\Http\Controllers\Api\TradeInPayoutController::class,'detail'])->whereUuid('id');
    Route::post('/payouts/{id}/prepare', [\App\Http\Controllers\Api\TradeInPayoutController::class,'prepare'])->whereUuid('id');
    Route::post('/payouts/{id}/cancel-preparation', [\App\Http\Controllers\Api\TradeInPayoutController::class,'cancel'])->whereUuid('id');
    Route::post('/payments/sepay/events/{id}/review', [\App\Http\Controllers\Api\SepayAdminController::class, 'review'])->whereNumber('id');
    Route::post('/orders/{id}/bank-payment', [\App\Http\Controllers\Api\CheckoutController::class, 'reconcile'])->whereUuid('id')->middleware('throttle:10,1,bank-reconcile:');
    Route::post('/orders/{id}/cancellation/review', [OrderCancellationController::class, 'review'])->whereUuid('id');
    Route::post('/orders/{id}/cancellation/received', [OrderCancellationController::class, 'received'])->whereUuid('id');
    Route::post('/orders/{id}/cancellation/refund', [OrderCancellationController::class, 'refund'])->whereUuid('id');
    Route::post('/trade-in/{id}/quotes', [TradeInQuoteController::class, 'revise'])->whereUuid('id')->middleware('throttle:20,1,quote-revision:');
    Route::get('/reviews', [ReviewController::class, 'adminIndex']);
    Route::post('/reviews/{id}/moderate', [ReviewController::class, 'moderate']);
    Route::post('/reviews/{id}/reply', [ReviewController::class, 'reply']);
    Route::get('/disputes', [DisputeController::class, 'adminIndex']);
    Route::post('/disputes/{id}/review', [DisputeController::class, 'review']);
    Route::post('/disputes/{id}/participants', [DisputeController::class, 'participant']);
    Route::post('/disputes/{id}/resolve', [DisputeController::class, 'resolve']);
});
Route::get('/operations/disputes', [DisputeController::class, 'inspectorIndex'])->middleware(['auth:sanctum', 'role:ADMIN,INSPECTOR']);
Route::get('/operations/inspectors', [TradeInOperationsController::class, 'inspectors'])->middleware(['auth:sanctum', 'role:ADMIN,INSPECTOR']);
Route::post('/operations/trade-in/{id}/start-inspection', [TradeInOperationsController::class, 'start'])->middleware(['auth:sanctum', 'role:ADMIN,INSPECTOR']);

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1,auth-register:');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
    Route::post('/forgot-password', [\App\Http\Controllers\Api\AccountController::class, 'forgotPassword'])->middleware('throttle:5,60,auth-forgot:');
    Route::post('/reset-password', [\App\Http\Controllers\Api\AccountController::class, 'resetPassword'])->middleware('throttle:10,1,auth-reset:');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/profile', [AuthController::class, 'profile']);
        Route::put('/profile', [\App\Http\Controllers\Api\AccountController::class, 'updateProfile'])->middleware('role:BUYER,ADMIN,INSPECTOR,CSKH');
        Route::put('/password', [\App\Http\Controllers\Api\AccountController::class, 'changePassword'])->middleware(['role:BUYER,ADMIN,INSPECTOR,CSKH', 'throttle:5,1,auth-password:']);
    });
});

Route::prefix('buyer/returns')->middleware(['auth:sanctum', 'role:BUYER'])->group(function () {
    Route::get('/', [OrderReturnController::class, 'index']);
    Route::post('/', [OrderReturnController::class, 'store']);
    Route::post('/{id}/shipment', [OrderReturnController::class, 'shipment']);
    Route::post('/{id}/cancel', [OrderReturnController::class, 'cancel']);
});
Route::get('/returns/{id}', [OrderReturnController::class, 'show'])->middleware('auth:sanctum');
Route::get('/returns/{id}/evidence/{index}', [OrderReturnController::class, 'evidence'])->whereNumber('index')->middleware('auth:sanctum');
Route::prefix('admin/returns')->middleware(['auth:sanctum', 'role:ADMIN'])->group(function () {
    Route::get('/', [OrderReturnController::class, 'adminIndex']);
    Route::post('/{id}/review', [OrderReturnController::class, 'review']);
    Route::post('/{id}/status', [OrderReturnController::class, 'status']);
});
Route::prefix('operations')->middleware(['auth:sanctum', 'role:ADMIN,INSPECTOR'])->group(function () {
    Route::get('/trade-in', [TradeInOperationsController::class, 'index']);
    Route::get('/grading-policies', [InspectorController::class, 'gradingPolicies']);
    Route::post('/trade-in/{id}/status', [TradeInOperationsController::class, 'status']);
    Route::post('/trade-in/{id}/inspect', [TradeInOperationsController::class, 'inspect']);
});

// ==========================================
// 2. PAYMENT GATEWAY WEBHOOK (Public Callback)
// ==========================================
Route::post('/payment/callback', [PaymentController::class, 'callback']);
Route::get('/payments/sepay/webhook',[\App\Http\Controllers\Api\SepayWebhookController::class,'health']);
Route::post('/payments/sepay/webhook',[\App\Http\Controllers\Api\SepayWebhookController::class,'receive'])->middleware('throttle:60,1,sepay-webhook:');
Route::post('/v1/payment/callback', [PaymentController::class, 'callback']);

// ==========================================
// 3. ADMIN ROLE PROTECTED ROUTES (/api/admin/* & /api/v1/admin/*)
// ==========================================
Route::prefix('admin/workspace')->middleware(['auth:sanctum', 'role:ADMIN'])->group(function () {
    Route::get('/imports', [\App\Http\Controllers\Api\CatalogImportController::class, 'index']);
    Route::get('/imports/template', [\App\Http\Controllers\Api\CatalogImportController::class, 'template']);
    Route::post('/imports', [\App\Http\Controllers\Api\CatalogImportController::class, 'preview'])->middleware('throttle:10,1,catalog-import:');
    Route::get('/imports/{id}', [\App\Http\Controllers\Api\CatalogImportController::class, 'show'])->whereUuid('id');
    Route::post('/imports/{id}/commit', [\App\Http\Controllers\Api\CatalogImportController::class, 'commit'])->whereUuid('id');
    Route::post('/imports/{id}/demos', [\App\Http\Controllers\Api\CatalogImportController::class, 'demos'])->whereUuid('id');
    Route::get('/import-rows/{id}', [\App\Http\Controllers\Api\CatalogImportController::class, 'row'])->whereUuid('id');
    Route::get('/source-offers', [\App\Http\Controllers\Api\CatalogImportController::class, 'offers']);
    Route::get('/overview', [AdminWorkspaceController::class, 'overview']);
    Route::get('/orders', [AdminWorkspaceController::class, 'orders']);
    Route::get('/orders/{id}', [AdminWorkspaceController::class, 'order']);
    Route::post('/orders/{id}/fulfillment', [AdminWorkspaceController::class, 'fulfill']);
    Route::get('/products', [AdminWorkspaceController::class, 'products']);
    Route::patch('/products/{id}', [AdminWorkspaceController::class, 'updateProduct']);
    Route::post('/photos', [AdminWorkspaceController::class, 'photo']);
    Route::get('/inventory', [AdminWorkspaceController::class, 'inventory']);
    Route::get('/catalog', [AdminWorkspaceController::class, 'catalog']);
    Route::post('/brands', [AdminWorkspaceController::class, 'createBrand']);
    Route::post('/categories', [AdminWorkspaceController::class, 'createCategory']);
    Route::get('/customers', [AdminWorkspaceController::class, 'customers']);
    Route::get('/returns', [AdminWorkspaceController::class, 'returns']);
    Route::get('/customers/{id}', [AdminWorkspaceController::class, 'customer']);
    Route::patch('/customers/{id}', [AdminWorkspaceController::class, 'updateCustomer']);
    Route::get('/settings', [AdminWorkspaceController::class, 'settings']);
    Route::put('/settings', [AdminWorkspaceController::class, 'updateSettings']);
});

Route::prefix('admin')
    ->middleware(['auth:sanctum', 'role:ADMIN'])
    ->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard']);
        Route::get('/users', [AdminController::class, 'users']);
        Route::post('/users/assign-role', [AdminController::class, 'assignRole']);
        Route::post('/product-models', [AdminController::class, 'createProductModel']);
        Route::get('/orders', [AdminController::class, 'orders']);
        Route::get('/roles', [AdminController::class, 'roles']);
        Route::get('/payouts', [AdminController::class, 'payouts']);
        Route::post('/payouts/{payoutId}/approve', [AdminController::class, 'approvePayout']);
        Route::post('/payouts/{payoutId}/reconcile', [AdminController::class, 'reconcilePayout']);
        Route::post('/listings/publish', [AdminController::class, 'publishListing']);
        Route::post('/listings/{deviceUnitId}/publish', [AdminController::class, 'publishListing']);
    });

Route::prefix('v1/admin')
    ->middleware(['auth:sanctum', 'role:ADMIN'])
    ->group(function () {
        Route::post('/listings/publish', [AdminController::class, 'publishListing']);
        Route::post('/listings/{deviceUnitId}/publish', [AdminController::class, 'publishListing']);
        Route::post('/payouts/{payoutId}/approve', [AdminController::class, 'approvePayout']);
    });

// ==========================================
// 4. INSPECTOR ROLE PROTECTED ROUTES (/api/inspector/*)
// ==========================================
Route::prefix('inspector')
    ->middleware(['auth:sanctum', 'role:INSPECTOR'])
    ->group(function () {
        Route::get('/queue', [InspectorController::class, 'queue']);
        Route::post('/inspections/start', [InspectorController::class, 'startInspection']);
        Route::post('/inspections/{inspectionId}/tests', [InspectorController::class, 'submitTests']);
        Route::post('/inspections/{inspectionId}/grade', [InspectorController::class, 'assessGrade']);
        Route::post('/inspections/{inspectionId}/valuation', [InspectorController::class, 'issueValuation']);
        Route::post('/device-passports/snapshot', [InspectorController::class, 'createPassportSnapshot']);
        Route::get('/grading-policies', [InspectorController::class, 'gradingPolicies']);
        Route::post('/device-units/{deviceUnitId}/second-life', [InspectorController::class, 'startSecondLife']);
    });

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/assistant/chat-passport', [AssistantController::class, 'chatPassport']);
    Route::post('/v1/assistant/chat-passport', [AssistantController::class, 'chatPassport']);
});

// ==========================================
// 5. BUYER ROLE PROTECTED ROUTES (/api/buyer/* & /api/v1/buyer/*)
// ==========================================
Route::prefix('buyer')
    ->middleware(['auth:sanctum', 'role:BUYER'])
    ->group(function () {
        Route::get('/listings', [BuyerController::class, 'listings']);
        Route::get('/listings/{listingId}', [BuyerController::class, 'showListing']);
        Route::get('/cart', [BuyerController::class, 'getCart']);
        Route::post('/cart/add', [BuyerController::class, 'addToCart']);
        Route::post('/cart/remove', [BuyerController::class, 'removeFromCart']);
        Route::post('/listings/{listingId}/reserve', [BuyerController::class, 'reserve']);
        Route::post('/checkout', [BuyerController::class, 'checkout']);
        Route::get('/orders', [BuyerController::class, 'orders']);
        Route::post('/orders/{id}/pay', [BuyerController::class, 'payOrder']);
        Route::post('/trade-in', [BuyerController::class, 'submitTradeIn']);
        Route::post('/trade-in/{id}/respond', [BuyerController::class, 'respondTradeIn']);
    });

Route::prefix('v1/buyer')
    ->middleware(['auth:sanctum', 'role:BUYER'])
    ->group(function () {
        Route::post('/orders/{id}/pay', [PaymentController::class, 'createPaymentUrl']);
        Route::post('/checkout', [BuyerController::class, 'checkout']);
    });

// ==========================================
// 6. C2B TRADE-IN WORKFLOW (/api/v1/trade-in/*)
// ==========================================
Route::prefix('v1/trade-in')
    ->middleware(['auth:sanctum', 'role:BUYER'])
    ->group(function () {
        Route::get('/', [TradeInRequestController::class, 'index']);
        Route::post('/estimate', [TradeInRequestController::class, 'estimate']);
        Route::post('/submit', [TradeInRequestController::class, 'submit']);
        Route::post('/{id}/respond', [TradeInRequestController::class, 'respond']);
        Route::get('/{id}/tracking', [TradeInRequestController::class, 'tracking']);
        Route::get('/{id}', [TradeInRequestController::class, 'show']);
    });

Route::prefix('trade-in')
    ->middleware(['auth:sanctum', 'role:BUYER'])
    ->group(function () {
        Route::post('/estimate', [TradeInRequestController::class, 'estimate']);
        Route::post('/submit', [TradeInRequestController::class, 'submit']);
        Route::post('/{id}/respond', [TradeInRequestController::class, 'respond']);
        Route::get('/{id}/tracking', [TradeInRequestController::class, 'tracking']);
        Route::get('/{id}', [TradeInRequestController::class, 'show']);
    });

Route::get('/v1/logistics/tracking/{trackingCode}', [TradeInRequestController::class, 'tracking'])->middleware('auth:sanctum');
Route::get('/logistics/tracking/{trackingCode}', [TradeInRequestController::class, 'tracking'])->middleware('auth:sanctum');
Route::post('/v1/trade-in/{id}/logistics-status', [TradeInOperationsController::class, 'status'])->middleware(['auth:sanctum', 'role:ADMIN,INSPECTOR']);
Route::post('/trade-in/{id}/logistics-status', [TradeInOperationsController::class, 'status'])->middleware(['auth:sanctum', 'role:ADMIN,INSPECTOR']);

// Authenticated customer after-sales: addresses and refund beneficiaries never use a public webhook.
Route::get('/return-shipping/{id}', [\App\Http\Controllers\Api\ReturnCarrierController::class,'show'])->whereUuid('id')->middleware('auth:sanctum');
Route::put('/return-shipping/{id}/address', [\App\Http\Controllers\Api\ReturnCarrierController::class,'address'])->whereUuid('id')->middleware(['auth:sanctum','role:BUYER']);
Route::post('/return-shipping/{id}/quote', [\App\Http\Controllers\Api\ReturnCarrierController::class,'quote'])->whereUuid('id')->middleware(['auth:sanctum','role:ADMIN','throttle:15,1,rma-quote:']);
Route::post('/return-shipping/{id}/shipment', [\App\Http\Controllers\Api\ReturnCarrierController::class,'create'])->whereUuid('id')->middleware(['auth:sanctum','role:ADMIN','throttle:5,1,rma-create:']);
Route::get('/refunds/{kind}/{id}', [\App\Http\Controllers\Api\CustomerRefundController::class,'show'])->whereIn('kind',['return','cancellation'])->whereUuid('id')->middleware('auth:sanctum');
Route::put('/refunds/{kind}/{id}/beneficiary', [\App\Http\Controllers\Api\CustomerRefundController::class,'save'])->whereIn('kind',['return','cancellation'])->whereUuid('id')->middleware(['auth:sanctum','role:BUYER','throttle:15,1,refund-beneficiary:']);
foreach (['prepare','complete','reopen'] as $refundAction) Route::post('/refunds/{kind}/{id}/'.$refundAction, [\App\Http\Controllers\Api\CustomerRefundController::class,$refundAction])->whereIn('kind',['return','cancellation'])->whereUuid('id')->middleware(['auth:sanctum','role:ADMIN','throttle:15,1,refund-action:']);
Route::post('/buyer/returns/{id}/evidence', [OrderReturnController::class,'addEvidence'])->whereUuid('id')->middleware(['auth:sanctum','role:BUYER','throttle:10,1,return-evidence:']);
foreach (['inspection','requestEvidence','extend'] as $returnAction) Route::post('/admin/returns/{id}/'.$returnAction, [OrderReturnController::class,$returnAction])->whereUuid('id')->middleware(['auth:sanctum','role:ADMIN']);

Route::post('/admin/shipments/{id}/request-return', [\App\Http\Controllers\Api\CarrierShippingController::class,'requestReturn'])->whereUuid('id')->middleware(['auth:sanctum','role:ADMIN','throttle:5,1,ghn-return:']);
