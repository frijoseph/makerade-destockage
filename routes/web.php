<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\Auth;
use App\Http\Controllers\CartSyncController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\MaintenanceAccessController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PromoController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\ShopController;
use App\Http\Controllers\TrackController;
use Illuminate\Routing\RedirectController;
use Illuminate\Support\Facades\Route;

Route::post('/acces-maintenance', MaintenanceAccessController::class)->middleware('throttle:6,1')->name('maintenance.access');

Route::get('/', [ShopController::class, 'home'])->name('home');
Route::get('/shop', [ShopController::class, 'shop'])->name('shop');
Route::get('/promotions', [ShopController::class, 'promotions'])->name('promotions');
Route::get('/best-deals', [ShopController::class, 'deals'])->name('deals');
Route::get('/new-arrivals', [ShopController::class, 'arrivals'])->name('arrivals');
Route::get('/brands', [ShopController::class, 'brands'])->name('brands');
Route::get('/blogs', [ShopController::class, 'blogs'])->name('blogs');
Route::get('/blog/{slug}', [ShopController::class, 'article'])->name('blog.show');
Route::get('/nos-sites', [ShopController::class, 'sites'])->name('sites');
Route::get('/contact', [ShopController::class, 'contact'])->name('contact');
Route::post('/contact', [ContactController::class, 'message'])->middleware('throttle:5,1')->name('contact.store');
Route::post('/newsletter', [ContactController::class, 'subscribe'])->middleware('throttle:5,1')->name('newsletter.store');
Route::post('/track-order', [ContactController::class, 'track'])->middleware('throttle:10,1')->name('track.lookup');
Route::get('/product/{slug}', [ShopController::class, 'product'])->name('product');
Route::get('/cart', [ShopController::class, 'cart'])->name('cart');
Route::post('/cart/capture', [CartSyncController::class, 'guest'])->middleware('throttle:20,1')->name('cart.capture');
Route::get('/wishlist', [ShopController::class, 'wishlist'])->name('wishlist');
Route::get('/account', [AccountController::class, 'show'])->name('account');

Route::prefix('account')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', RedirectController::class)->defaults('destination', '/account')->defaults('status', 302);
        Route::get('/register', RedirectController::class)->defaults('destination', '/account')->defaults('status', 302);
        Route::post('/login', [Auth\CustomerAuthController::class, 'login'])->middleware('throttle:8,1')->name('account.login');
        Route::post('/register', [Auth\CustomerAuthController::class, 'register'])->middleware('throttle:6,1')->name('account.register');
        Route::get('/forgot-password', [Auth\PasswordResetController::class, 'request'])->name('password.request');
        Route::post('/forgot-password', [Auth\PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
        Route::get('/reset-password/{token}', [Auth\PasswordResetController::class, 'reset'])->name('password.reset');
        Route::post('/reset-password', [Auth\PasswordResetController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
    });

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [Auth\CustomerAuthController::class, 'logout'])->name('account.logout');
        Route::put('/profile', [AccountController::class, 'profile'])->name('account.profile');
        Route::post('/cart/sync', CartSyncController::class)->middleware('throttle:30,1')->name('cart.sync');
        Route::post('/inbox/{message}/read', [AccountController::class, 'readMessage'])->name('account.inbox.read');
        Route::put('/password', [AccountController::class, 'password'])->name('account.password');
        Route::post('/claim-order', [AccountController::class, 'claim'])->name('account.claim');
    });
});

Route::post('/t', TrackController::class)->middleware('throttle:120,1')->name('track.event');
Route::post('/promo/coupon', [PromoController::class, 'coupon'])->middleware('throttle:40,1')->name('promo.coupon');
Route::post('/popups/{popup}/event', [PromoController::class, 'event'])->middleware('throttle:60,1')->name('popups.event');
Route::post('/wheel/spin', [PromoController::class, 'spin'])->middleware('throttle:10,1')->name('wheel.spin');
Route::get('/track-order', [ShopController::class, 'track'])->name('track');

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/pwa/icon/{size}.png', [PwaController::class, 'icon'])->whereNumber('size')->name('pwa.icon');
Route::get('/offline', [PwaController::class, 'offline'])->name('pwa.offline');
Route::get('/push/key', [PushController::class, 'key'])->name('push.key');
Route::post('/push/unsubscribe', [PushController::class, 'unsubscribe'])->middleware('throttle:20,1')->name('push.unsubscribe');
Route::post('/push/commande/{order:number}', [PushController::class, 'subscribeCustomer'])->middleware(['signed', 'throttle:10,1'])->name('push.customer');
Route::get('/page/{slug}', [ShopController::class, 'info'])->name('info');
Route::get('/offres/{event:slug}', [EventController::class, 'show'])->name('event');
Route::get('/offres/{event:slug}/pack/{offer}', [EventController::class, 'pack'])->where('offer', '[a-z0-9]+')->name('event.pack');

Route::post('/assistant/message', [AssistantController::class, 'message'])->middleware('throttle:assistant')->name('assistant.message');
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1')->name('checkout.store');
Route::get('/commande/{order:number}', [CheckoutController::class, 'show'])->middleware('signed')->name('checkout.show');
Route::get('/commande/{order:number}/paiement', [PaymentController::class, 'show'])->middleware('signed')->name('checkout.pay');
Route::post('/commande/{order:number}/paiement', [PaymentController::class, 'store'])->middleware(['signed', 'throttle:10,1'])->name('checkout.pay.store');
Route::get('/commande/{order:number}/recu', [CheckoutController::class, 'receipt'])->middleware('signed')->name('checkout.receipt');

/*
|--------------------------------------------------------------------------
| Back office
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [Admin\AuthController::class, 'create'])->name('login');
    Route::post('/login', [Admin\AuthController::class, 'store'])->middleware('throttle:6,1')->name('login.store');

    Route::middleware(['auth', 'admin', 'password.fresh'])->group(function () {
        Route::post('/logout', [Admin\AuthController::class, 'destroy'])->name('logout');
        Route::get('/mot-de-passe', [Admin\ProfileController::class, 'forceForm'])->name('password.force');
        Route::put('/mot-de-passe', [Admin\ProfileController::class, 'forceUpdate'])->middleware('throttle:6,1')->name('password.change');

        Route::get('/', Admin\DashboardController::class)->name('dashboard');
        Route::get('/search', Admin\SearchController::class)->name('search');
        Route::post('/push/subscribe', [PushController::class, 'subscribeAdmin'])->name('push.subscribe');
        Route::post('/push/test', [PushController::class, 'test'])->name('push.test');

        Route::get('/media', [Admin\MediaController::class, 'index'])->name('media.index');
        Route::get('/media/browse', [Admin\MediaController::class, 'browse'])->name('media.browse');
        Route::post('/media/folders', [Admin\MediaController::class, 'storeFolder'])->name('media.folders.store');
        Route::put('/media/folders/{folder}', [Admin\MediaController::class, 'updateFolder'])->name('media.folders.update');
        Route::delete('/media/folders/{folder}', [Admin\MediaController::class, 'destroyFolder'])->name('media.folders.destroy');
        Route::post('/media/files', [Admin\MediaController::class, 'upload'])->middleware('throttle:60,1')->name('media.upload');
        Route::put('/media/files/{file}', [Admin\MediaController::class, 'updateFile'])->name('media.files.update');
        Route::delete('/media/files/{file}', [Admin\MediaController::class, 'destroyFile'])->name('media.files.destroy');
        Route::post('/media/optimize', [Admin\MediaController::class, 'optimize'])->middleware('throttle:6,1')->name('media.optimize');
        Route::get('/media/zip/{folder}', [Admin\MediaController::class, 'zip'])->name('media.zip');

        Route::post('/content/generate', [Admin\ContentWriterController::class, 'generate'])->middleware('throttle:40,1')->name('content.generate');

        Route::get('/profile', [Admin\ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [Admin\ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [Admin\ProfileController::class, 'password'])->middleware('throttle:6,1')->name('profile.password');

        Route::get('/visitors', Admin\VisitorController::class)->name('visitors.index');
        Route::get('/reports', [Admin\ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/pdf', [Admin\ReportController::class, 'pdf'])->name('reports.pdf');
        Route::post('/reports/mail', [Admin\ReportController::class, 'mail'])->middleware('throttle:6,1')->name('reports.mail');
        Route::get('/reports/compare', [Admin\ReportController::class, 'compare'])->name('reports.compare');
        Route::get('/reports/compare/excel', [Admin\ReportController::class, 'compareExcel'])->name('reports.compare.excel');
        Route::get('/reports/compare/pdf', [Admin\ReportController::class, 'comparePdf'])->name('reports.compare.pdf');
        Route::get('/reports/excel', [Admin\ReportController::class, 'excel'])->name('reports.excel');
        Route::get('/reports/export', [Admin\ReportController::class, 'export'])->name('reports.export');

        Route::get('/orders', [Admin\OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/create', [Admin\OrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [Admin\OrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/{order}', [Admin\OrderController::class, 'show'])->name('orders.show');
        Route::get('/orders/{order}/preview', [Admin\OrderController::class, 'preview'])->name('orders.preview');
        Route::get('/orders/{order}/print/{document}', [Admin\OrderController::class, 'print'])->whereIn('document', ['delivery', 'receipt', 'ticket'])->name('orders.print');
        Route::patch('/orders/{order}/status', [Admin\OrderController::class, 'updateStatus'])->name('orders.status');
        Route::patch('/orders/{order}/payment', [Admin\OrderController::class, 'updatePayment'])->name('orders.payment');
        Route::patch('/orders/{order}/shipping', [Admin\OrderController::class, 'updateShipping'])->name('orders.shipping');
        Route::patch('/payments/{payment}', [Admin\OrderController::class, 'reviewPayment'])->name('payments.review');
        Route::get('/payments/{payment}/proof', [Admin\OrderController::class, 'proof'])->name('payments.proof');

        Route::get('/photos', [Admin\ProductPhotoController::class, 'index'])->name('photos.index');
        Route::get('/photos/ids', [Admin\ProductPhotoController::class, 'ids'])->name('photos.ids');
        Route::get('/photos/export', [Admin\ProductPhotoController::class, 'export'])->name('photos.export');
        Route::post('/photos/{product}/mask', [Admin\ProductPhotoController::class, 'mask'])->middleware('throttle:200,1')->name('photos.mask');
        Route::post('/photos/bulk', [Admin\ProductPhotoController::class, 'bulk'])->middleware('throttle:30,1')->name('photos.bulk');
        Route::get('/photos/{product}', [Admin\ProductPhotoController::class, 'show'])->name('photos.show');
        Route::post('/photos/{product}/process', [Admin\ProductPhotoController::class, 'process'])->middleware('throttle:200,1')->name('photos.process');
        Route::post('/photos/{product}/approve', [Admin\ProductPhotoController::class, 'approve'])->name('photos.approve');
        Route::post('/photos/{product}/reject', [Admin\ProductPhotoController::class, 'reject'])->name('photos.reject');
        Route::post('/photos/{product}/revert', [Admin\ProductPhotoController::class, 'revert'])->name('photos.revert');

        Route::get('/products/export', [Admin\ProductImportController::class, 'export'])->name('products.export');
        Route::get('/products/template', [Admin\ProductImportController::class, 'template'])->name('products.template');
        Route::get('/products/import', [Admin\ProductImportController::class, 'create'])->name('products.import');
        Route::post('/products/import', [Admin\ProductImportController::class, 'preview'])->middleware('throttle:20,1')->name('products.import.preview');
        Route::post('/products/import/apply', [Admin\ProductImportController::class, 'store'])->middleware('throttle:10,1')->name('products.import.store');
        Route::resource('products', Admin\ProductController::class)->except('show');
        Route::resource('categories', Admin\CategoryController::class)->except('show');
        Route::resource('brands', Admin\BrandController::class)->except('show');

        Route::get('/customers', [Admin\CustomerController::class, 'index'])->name('customers.index');
        Route::post('/customers', [Admin\CustomerController::class, 'store'])->name('customers.store');
        Route::get('/customers/{customer}', [Admin\CustomerController::class, 'show'])->name('customers.show');
        Route::resource('campaigns', Admin\CampaignController::class)->only(['index', 'create', 'store', 'show', 'destroy']);
        Route::get('/automations', [Admin\AutomationController::class, 'index'])->name('automations.index');
        Route::get('/abandoned-carts', [Admin\AutomationController::class, 'carts'])->name('carts.index');
        Route::put('/automations/{automation}', [Admin\AutomationController::class, 'update'])->name('automations.update');

        Route::get('/stock', [Admin\StockController::class, 'index'])->name('stock.index');
        Route::post('/stock', [Admin\StockController::class, 'store'])->name('stock.store');
        Route::get('/stock/inventaire', [Admin\InventoryController::class, 'index'])->name('stock.inventory');
        Route::post('/stock/inventaire', [Admin\InventoryController::class, 'store'])->name('stock.inventory.store');

        Route::resource('pages', Admin\PageController::class)->except('show');
        Route::patch('popups/{popup}/toggle', [Admin\PopupController::class, 'toggle'])->name('popups.toggle');
        Route::resource('popups', Admin\PopupController::class)->except('show');
        Route::resource('events', Admin\EventPageController::class)->except('show');
        Route::patch('/events/{event}/toggle', [Admin\EventPageController::class, 'toggle'])->name('events.toggle');
        Route::patch('/promotions/{promotion}/toggle', [Admin\PromotionController::class, 'toggle'])->name('promotions.toggle');
        Route::post('/promotions/{promotion}/duplicate', [Admin\PromotionController::class, 'duplicate'])->name('promotions.duplicate');
        Route::resource('promotions', Admin\PromotionController::class)->except('show');
        Route::get('/coupons', [Admin\CouponController::class, 'index'])->name('coupons.index');
        Route::post('/coupons', [Admin\CouponController::class, 'store'])->name('coupons.store');
        Route::put('/coupons/{coupon}', [Admin\CouponController::class, 'update'])->name('coupons.update');
        Route::delete('/coupons/{coupon}', [Admin\CouponController::class, 'destroy'])->name('coupons.destroy');

        Route::get('/assistant', [Admin\AssistantController::class, 'index'])->name('assistant.index');
        Route::post('/assistant/test', [Admin\AssistantController::class, 'test'])->middleware('throttle:20,1')->name('assistant.test');
        Route::post('/assistant/purge', [Admin\AssistantController::class, 'purge'])->name('assistant.purge');
        Route::get('/assistant/{conversation}', [Admin\AssistantController::class, 'show'])->name('assistant.show');
        Route::delete('/assistant/{conversation}', [Admin\AssistantController::class, 'destroy'])->name('assistant.destroy');

        Route::get('/messages', [Admin\MessageController::class, 'index'])->name('messages.index');
        Route::get('/messages/{message}', [Admin\MessageController::class, 'show'])->name('messages.show');
        Route::delete('/messages/{message}', [Admin\MessageController::class, 'destroy'])->name('messages.destroy');
        Route::get('/subscribers', [Admin\MessageController::class, 'subscribers'])->name('subscribers.index');
        Route::get('/subscribers/export', [Admin\MessageController::class, 'export'])->name('subscribers.export');

        Route::middleware('admin:admin')->group(function () {
            Route::post('/settings/emails/test', [Admin\SettingController::class, 'testMail'])->middleware('throttle:6,1')->name('settings.mail-test');
            Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
            Route::post('/users', [Admin\UserController::class, 'store'])->name('users.store');
            Route::put('/users/{user}', [Admin\UserController::class, 'update'])->name('users.update');
            Route::delete('/users/{user}', [Admin\UserController::class, 'destroy'])->name('users.destroy');
            Route::post('/zones', [Admin\DeliveryZoneController::class, 'store'])->name('zones.store');
            Route::put('/zones/{zone}', [Admin\DeliveryZoneController::class, 'update'])->name('zones.update');
            Route::delete('/zones/{zone}', [Admin\DeliveryZoneController::class, 'destroy'])->name('zones.destroy');

            Route::get('/settings/{group?}', [Admin\SettingController::class, 'edit'])->name('settings.edit');
            Route::put('/settings/{group}', [Admin\SettingController::class, 'update'])->name('settings.update');
        });
    });
});
