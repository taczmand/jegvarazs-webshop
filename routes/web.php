<?php

use App\Http\Controllers\Admin\AppointmentController;
use App\Http\Controllers\Admin\AttributeController;
use App\Http\Controllers\Admin\Auth\AdminLoginController;
use App\Http\Controllers\Admin\AutomatedEmailController;
use App\Http\Controllers\Admin\BasicDataController;
use App\Http\Controllers\Admin\BasicMediaController;
use App\Http\Controllers\Admin\BlogsController;
use App\Http\Controllers\Admin\BrandController;
use App\Http\Controllers\Admin\BulkEmailController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\CompanySiteController;
use App\Http\Controllers\Admin\ContractController;
use App\Http\Controllers\Admin\ContractProductsReportController;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LaravelLogController;
use App\Http\Controllers\Admin\DownloadsController;
use App\Http\Controllers\Admin\DeliveryNoteController;
use App\Http\Controllers\Admin\GoodsReceiptController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\LeadConversionReportController;
use App\Http\Controllers\Admin\LeadController;
use App\Http\Controllers\Admin\OfferController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\OrderStatusesController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\Admin\PartnerSearchController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ProductGroupController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\PartnerOfferController as AdminPartnerOfferController;
use App\Http\Controllers\Admin\RegulationController;
use App\Http\Controllers\Admin\SalesInvoiceController;
use App\Http\Controllers\Admin\ShippingMethodController;
use App\Http\Controllers\Admin\StatController;
use App\Http\Controllers\Admin\SensorReportController;
use App\Http\Controllers\Admin\SatisfactionSurveyController;
use App\Http\Controllers\Admin\StockStatusesController;
use App\Http\Controllers\Admin\TagController;
use App\Http\Controllers\Admin\TaxCategoryController;
use App\Http\Controllers\Admin\UnitController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VehicleController;
use App\Http\Controllers\Admin\VehicleKmController;
use App\Http\Controllers\Admin\WarehouseController;
use App\Http\Controllers\Admin\StocktakeController;
use App\Http\Controllers\Admin\WarehouseTransferController;
use App\Http\Controllers\Admin\WorksheetController;
use App\Http\Controllers\Admin\WorksheetProductsByWorkerReportController;
use App\Http\Controllers\Admin\CashReceiptController;
use App\Http\Controllers\CartController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\FacebookWebhookController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PagesController;
use App\Http\Controllers\PartnerOfferController as ShopPartnerOfferController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SatisfactionSurveyController as ShopSatisfactionSurveyController;
use App\Http\Controllers\ShopCustomerController;
use App\Http\Controllers\SimplePayController;
use App\Http\Middleware\Incognito;
use App\Models\Order;
use App\Services\PermissionBootstrapService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/incognito', [PagesController::class, 'incognito']);

Route::get('/idopontfoglalas', [PagesController::class, 'appointment'])->name('appointment');
Route::get('/ajanlatkeres', [PagesController::class, 'offer'])->name('offer');

Route::get('/reset-carts', [CartController::class, 'resetCarts']);

Route::get('/facebook/webhook', [FacebookWebhookController::class, 'verify']);
Route::post('/facebook/webhook', [FacebookWebhookController::class, 'handle']);

Route::get('/facebook/refresh-token', function () {
    abort_unless(
        request('key') === env('FB_REFRESH_KEY'),
        403
    );

    Artisan::call('facebook:refresh-token');

    return response()->json([
        'status' => 'ok',
        'output' => Artisan::output(),
    ]);
});

Route::get('/clients/sync', function () {
    $requestKey = request('secret-key') ?? request('secret_key') ?? request('key');
    $expectedKey = env('SYNC_CLIENTS_KEY') ?: env('ARTISAN_SECRET_KEY');

    abort_unless(
        $expectedKey && hash_equals((string) $expectedKey, (string) $requestKey),
        403
    );

    Artisan::call('clients:sync');

    return response()->json([
        'status' => 'ok',
        'output' => Artisan::output(),
    ]);
});

Route::get('/products/reindex', function () {
    $requestKey = request('secret-key') ?? request('secret_key') ?? request('key') ?? request('token');
    $expectedKey = env('PRODUCTS_REINDEX_KEY') ?: env('ARTISAN_SECRET_KEY');

    abort_unless(
        $expectedKey && hash_equals((string) $expectedKey, (string) $requestKey),
        403
    );

    $args = [];
    if (request()->filled('id')) {
        $args['--id'] = (string) request('id');
    }
    if (request()->filled('chunk')) {
        $args['--chunk'] = (string) request('chunk');
    }

    Artisan::call('products:reindex', $args);

    return response()->json([
        'status' => 'ok',
        'output' => Artisan::output(),
    ]);
});


Route::get('/automatizacio/kuldes', [AutomatedEmailController::class, 'sendTodayEmails'])->name('automated-emails.send-today-emails');

Route::get('/automatizacio/jogosultsagok/szinkron', function (Request $request, PermissionBootstrapService $permissionBootstrapService) {
    abort_unless(
        $request->input('token') === config('permission_bootstrap.token'),
        403
    );

    return response()->json([
        'status' => 'ok',
        'result' => $permissionBootstrapService->syncAllPermissionsForConfiguredUsers(),
    ]);
})->name('automation.permissions.sync');

//Route::get('workauto', [AutomatedEmailController::class, 'workAuto'])->name('workauto'); // ideiglenes kellhet

//Route::middleware([Incognito::class])->group(function () {

    // Admin
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/bejelentkezes', [AdminLoginController::class, 'showLoginForm'])->name('login');
        Route::post('/bejelentkezes', [AdminLoginController::class, 'login']);
        Route::get('/kijelentkezes', [AdminLoginController::class, 'logout']);

        Route::middleware(['admin.auth', 'ensure.monthly_vehicle_km'])->group(function () {
            Route::get('contract/{id}/pdf', [ContractController::class, 'getPdf'])->name('contract.pdf');
            Route::post('contract/preview', [ContractController::class, 'previewPdf'])->name('contract.preview');
            /* Dashboard */

            Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
            Route::get('/dashboard/hu-public-holidays', [DashboardController::class, 'huPublicHolidays'])->name('dashboard.hu-public-holidays');
            Route::get('/profil', [UserController::class, 'profil'])->name('profile');




            /* Bolt kezelés - Értékesítés */

            // Rendelések
            Route::get('/ertekesites/rendelesek', [AdminOrderController::class, 'index'])->name('orders.index');
            Route::get('/ertekesites/rendelesek/data', [AdminOrderController::class, 'data'])->name('orders.data');
            Route::get('/ertekesites/rendeles/{id}', [AdminOrderController::class, 'show'])->name('orders.order');
            Route::get('/ertekesites/rendeles/{id}/items', [AdminOrderController::class, 'items'])->name('orders.items');
            Route::get('/ertekesites/rendeles/{id}/history', [AdminOrderController::class, 'history'])->name('orders.history');
            Route::post('/ertekesites/rendelesek', [AdminOrderController::class, 'store'])->name('orders.store');
            Route::put('/ertekesites/rendelesek/{order}', [AdminOrderController::class, 'update'])->name('orders.update');
            Route::delete('/ertekesites/rendelesek/{order}', [AdminOrderController::class, 'destroy'])->name('orders.destroy');

            // Kuponok
            Route::get('/ertekesites/kuponok', [CouponController::class, 'index'])->name('coupons.index');
            Route::get('/ertekesites/kuponok/data', [CouponController::class, 'data'])->name('coupons.data');
            Route::post('/ertekesites/kuponok', [CouponController::class, 'store'])->name('coupons.store');
            Route::put('/ertekesites/kuponok/{order}', [CouponController::class, 'update'])->name('coupons.update');
            Route::delete('/ertekesites/kuponok/{order}', [CouponController::class, 'destroy'])->name('coupons.destroy');

            // Vevők és partnerek
            Route::get('/ertekesites/vevok', [CustomerController::class, 'index'])->name('customers.index');
            Route::get('/ertekesites/vevok/kereses', [CustomerController::class, 'search'])->name('customers.search');
            Route::get('/ertekesites/vevok/data', [CustomerController::class, 'data'])->name('customers.data');
            Route::get('/ertekesites/vevo/{id}', [CustomerController::class, 'show'])->name('customers.customer');
            Route::get('/ertekesites/vevo/{id}/cimek', [CustomerController::class, 'addresses'])->name('customers.addresses');
            Route::post('/ertekesites/vevo', [CustomerController::class, 'update'])->name('customers.update');
            Route::post('/ertekesites/vevo/letrehozas', [CustomerController::class, 'store'])->name('customers.store');
            Route::delete('/ertekesites/vevok/{id}', [CustomerController::class, 'destroy'])->name('customers.destroy');
            Route::delete('/ertekesites/vevo/kosar/torol/{id}', [CustomerController::class, 'deleteCartItem'])->name('customers.cart.delete_item');
            Route::post('/ertekesites/vevo/szallitasi-cim', [CustomerController::class, 'updateShippingAddress'])->name('customers.update_shipping_address');
            Route::post('/ertekesites/vevo/szamlazasi-cim', [CustomerController::class, 'updateBillingAddress'])->name('customers.update_billing_address');
            Route::delete('/ertekesites/vevo/szallitasi-cim/torol', [CustomerController::class, 'destroyShippingAddress'])->name('customers.destroy_shipping_address');
            Route::delete('/ertekesites/vevo/szamlazasi-cim/torol', [CustomerController::class, 'destroyBillingAddress'])->name('customers.destroy_billing_address');
            Route::delete('/ertekesites/vevo/{id}', [CustomerController::class, 'destroy'])->name('customers.destroy');

            Route::get('/ertekesites/partner/arazo/{id}/', [CustomerController::class, 'showProductsToPartner'])->name('customers.show_products_to_partner');
            Route::post('/ertekesites/partner/arazo', [CustomerController::class, 'setProductPriceToPartner'])->name('customers.set_product_price_to_partner');
            Route::post('/ertekesites/partner/szazalek', [CustomerController::class, 'setProductPricePercentToPartner'])->name('customers.set_product_price_percent_to_partner');
            Route::post('/ertekesites/partner/szazalek-kategoria', [CustomerController::class, 'setProductPricePercentToPartnerByCategory'])->name('customers.set_product_price_percent_to_partner_by_category');
            Route::delete('/ertekesites/partner/arazo', [CustomerController::class, 'destroyProductPriceToPartner'])->name('customers.destroy_product_price_to_partner');
            Route::delete('/ertekesites/partner/arazo/torol', [CustomerController::class, 'destroyAllProductPriceToPartner'])->name('customers.destroy_all_product_price_to_partner');


            /* Bolt kezelés - Termékek */

            // Összes termék
            Route::get('/termekek', [AdminProductController::class, 'index'])->name('products.index');
            Route::get('/termekek/kategoriakkal', [AdminProductController::class, 'fetchWithCategories'])->name('products.list-with-categories');
            Route::get('/termekek/search', [AdminProductController::class, 'search'])->name('products.search');
            Route::get('/termekek/data', [AdminProductController::class, 'data'])->name('products.data');
            Route::get('/termekek/meta', [AdminProductController::class, 'meta'])->name('products.meta');
            Route::get('/termekek/export', [AdminProductController::class, 'export'])->name('products.export');
            Route::get('/termekek/{id}', [AdminProductController::class, 'show'])->name('products.get');
            Route::post('/termekek', [AdminProductController::class, 'store'])->name('products.store');
            Route::post('/termekek/quick', [AdminProductController::class, 'quickStore'])->name('products.quick-store');
            Route::put('/termekek/{id}', [AdminProductController::class, 'update'])->name('products.update');
            Route::get('/termekek/{id}/tortenet/data', [AdminProductController::class, 'historyData'])->name('products.history.data');
            Route::get('/termekek/{id}/stocks/data', [AdminProductController::class, 'stocksData'])->name('products.stocks.data');
            Route::patch('/termekek/update-photo-alt', [AdminProductController::class, 'updateProductPhotoAlt'])->name('products.update_product_photo_alt');
            Route::patch('/termekek/set-primary-photo', [AdminProductController::class, 'setPrimaryProductPhoto'])->name('products.set_primary_product_photo');
            Route::post('/termekek/update-inline', [AdminProductController::class, 'setProductInline'])->name('products.set_product_inline');
            Route::delete('/termekek/delete-photo', [AdminProductController::class, 'deleteProductPhoto'])->name('products.delete_product_photo');
            Route::delete('/termekek/{id}', [AdminProductController::class, 'destroy'])->name('products.destroy');
            Route::post('/termekek/{id}/upload-photos', [AdminProductController::class, 'uploadProductPhotos'])->name('products.upload_product_photo');

            Route::get('/termekek/{id}/mennyisegi-kedvezmenyek', [AdminProductController::class, 'quantityDiscounts'])->name('products.quantity_discounts');
            Route::post('/termekek/{id}/mennyisegi-kedvezmenyek', [AdminProductController::class, 'storeQuantityDiscount'])->name('products.quantity_discounts.store');
            Route::put('/termekek/mennyisegi-kedvezmenyek/{discount}', [AdminProductController::class, 'updateQuantityDiscount'])->name('products.quantity_discounts.update');
            Route::delete('/termekek/mennyisegi-kedvezmenyek/{discount}', [AdminProductController::class, 'destroyQuantityDiscount'])->name('products.quantity_discounts.destroy');

            // Kategóriák
            Route::get('/kategoriak', [CategoryController::class, 'index'])->name('categories.index');
            Route::get('/kategoriak/data', [CategoryController::class, 'data'])->name('categories.data');
            Route::get('/kategoriak/fetch', [CategoryController::class, 'fetch'])->name('categories.fetch');
            Route::post('/kategoriak', [CategoryController::class, 'store'])->name('categories.store');
            Route::put('/kategoriak/{id}', [CategoryController::class, 'update'])->name('categories.update');
            Route::delete('/kategoriak/{id}', [CategoryController::class, 'destroy'])->name('products.destroy');

            // Termékcsoportok
            Route::get('/termekcsoportok', [ProductGroupController::class, 'index'])->name('product-groups.index');
            Route::get('/termekcsoportok/data', [ProductGroupController::class, 'data'])->name('product-groups.data');
            Route::get('/termekcsoportok/{id}', [ProductGroupController::class, 'show'])->name('product-groups.show');
            Route::post('/termekcsoportok', [ProductGroupController::class, 'store'])->name('product-groups.store');
            Route::put('/termekcsoportok/{id}', [ProductGroupController::class, 'update'])->name('product-groups.update');
            Route::delete('/termekcsoportok/{id}', [ProductGroupController::class, 'destroy'])->name('product-groups.destroy');

            Route::get('/termekcsoportok/{id}/mennyisegi-kedvezmeny', [ProductGroupController::class, 'quantityDiscount'])->name('product-groups.quantity-discount');
            Route::post('/termekcsoportok/{id}/mennyisegi-kedvezmeny', [ProductGroupController::class, 'upsertQuantityDiscount'])->name('product-groups.quantity-discount.upsert');
            Route::delete('/termekcsoportok/{id}/mennyisegi-kedvezmeny', [ProductGroupController::class, 'destroyQuantityDiscount'])->name('product-groups.quantity-discount.destroy');

            Route::get('/termekcsoportok/{id}/termekek', [ProductGroupController::class, 'products'])->name('product-groups.products');
            Route::get('/termekcsoportok/{id}/termekek/katalogus', [ProductGroupController::class, 'productsCatalog'])->name('product-groups.products.catalog');
            Route::post('/termekcsoportok/{id}/termekek/add', [ProductGroupController::class, 'addProducts'])->name('product-groups.products.add');
            Route::post('/termekcsoportok/{id}/kategoriak/add', [ProductGroupController::class, 'addCategory'])->name('product-groups.categories.add');
            Route::post('/termekcsoportok/{id}/termekek/remove', [ProductGroupController::class, 'removeProducts'])->name('product-groups.products.remove');
            Route::post('/termekcsoportok/{id}/termekek/sync', [ProductGroupController::class, 'syncProducts'])->name('product-groups.products.sync');

            // Egyedi tulajdonságok
            Route::get('/tulajdonsagok', [AttributeController::class, 'index'])->name('attributes.index');
            Route::get('/tulajdonsagok/data', [AttributeController::class, 'data'])->name('attributes.data');
            Route::post('/tulajdonsagok', [AttributeController::class, 'store'])->name('attributes.store');
            Route::put('tulajdonsagok/{id}', [AttributeController::class, 'update'])->name('attributes.update');
            Route::delete('/tulajdonsagok/{id}', [AttributeController::class, 'destroy'])->name('attributes.destroy');

            // Raktározás - Raktárak
            Route::get('/raktarozas/raktarak', [WarehouseController::class, 'index'])->name('warehouses.index');
            Route::get('/raktarozas/raktarak/data', [WarehouseController::class, 'data'])->name('warehouses.data');
            Route::post('/raktarozas/raktarak', [WarehouseController::class, 'store'])->name('warehouses.store');
            Route::put('/raktarozas/raktarak/{id}', [WarehouseController::class, 'update'])->name('warehouses.update');
            Route::delete('/raktarozas/raktarak/{id}', [WarehouseController::class, 'destroy'])->name('warehouses.destroy');

            // Raktározás - Raktárközi átvezetések
            Route::get('/raktarozas/raktarkozi-atvezetesek', [WarehouseTransferController::class, 'index'])->name('warehouse-transfers.index');
            Route::get('/raktarozas/raktarkozi-atvezetesek/data', [WarehouseTransferController::class, 'data'])->name('warehouse-transfers.data');
            Route::post('/raktarozas/raktarkozi-atvezetesek', [WarehouseTransferController::class, 'store'])->name('warehouse-transfers.store');
            Route::get('/raktarozas/raktarkozi-atvezetesek/{id}', [WarehouseTransferController::class, 'show'])->name('warehouse-transfers.show');
            Route::get('/raktarozas/raktarkozi-atvezetesek/{id}/pdf', [WarehouseTransferController::class, 'pdf'])->name('warehouse-transfers.pdf');
            Route::put('/raktarozas/raktarkozi-atvezetesek/{id}', [WarehouseTransferController::class, 'update'])->name('warehouse-transfers.update');
            Route::post('/raktarozas/raktarkozi-atvezetesek/preview-pdf', [WarehouseTransferController::class, 'previewPdf'])->name('warehouse-transfers.preview-pdf');
            Route::post('/raktarozas/raktarkozi-atvezetesek/{id}/issue-pdf', [WarehouseTransferController::class, 'issuePdf'])->name('warehouse-transfers.issue-pdf');
            Route::delete('/raktarozas/raktarkozi-atvezetesek/{id}', [WarehouseTransferController::class, 'destroy'])->name('warehouse-transfers.destroy');

            Route::get('/dev/stock-set-20', function () {
                $token = (string) request()->query('token', '');
                $expectedToken = (string) env('DEV_STOCK_RESET_TOKEN', '');

                if ($expectedToken !== '') {
                    abort_unless(hash_equals($expectedToken, $token), 403);
                } else {
                    abort_unless(app()->environment(['local', 'staging']), 404);
                }

                $updates = [
                    'quantity' => 20,
                    'updated_at' => now(),
                ];

                if (Schema::hasColumn('product_stocks', 'available_quantity')) {
                    $updates['available_quantity'] = 20;
                }

                $now = now();
                $hasAvailable = Schema::hasColumn('product_stocks', 'available_quantity');

                $warehouseIds = DB::table('warehouses')->orderBy('id')->pluck('id')->all();

                $productIdQuery = DB::table('products')->orderBy('id')->select('id');

                $upsertedRows = 0;
                foreach ($warehouseIds as $warehouseId) {
                    $productIdQuery->clone()->chunkById(500, function ($chunk) use ($warehouseId, $hasAvailable, $now, &$upsertedRows) {
                        $rows = [];
                        foreach ($chunk as $p) {
                            $row = [
                                'warehouse_id' => (int) $warehouseId,
                                'product_id' => (int) $p->id,
                                'quantity' => 20,
                                'updated_at' => $now,
                                'created_at' => $now,
                            ];
                            if ($hasAvailable) {
                                $row['available_quantity'] = 20;
                            }
                            $rows[] = $row;
                        }

                        if (!empty($rows)) {
                            DB::table('product_stocks')->upsert(
                                $rows,
                                ['warehouse_id', 'product_id'],
                                array_keys($rows[0])
                            );
                            $upsertedRows += count($rows);
                        }
                    }, 'id');
                }

                return response()->json([
                    'message' => 'OK',
                    'warehouses' => count($warehouseIds),
                    'upserted_rows' => $upsertedRows,
                ]);
            })->name('dev.stock-set-20');

            // Raktározás - Leltár
            Route::get('/raktarozas/leltar', [StocktakeController::class, 'index'])->name('warehouse.stocktakes.index');
            Route::get('/raktarozas/leltar/create', [StocktakeController::class, 'index'])->name('warehouse.stocktakes.create');
            Route::get('/raktarozas/leltar/data', [StocktakeController::class, 'data'])->name('warehouse.stocktakes.data');
            Route::post('/raktarozas/leltar', [StocktakeController::class, 'store'])->name('warehouse.stocktakes.store');
            Route::get('/raktarozas/leltar/products', [StocktakeController::class, 'products'])->name('warehouse.stocktakes.products');
            Route::get('/raktarozas/leltar/{id}/products', [StocktakeController::class, 'products'])->whereNumber('id')->name('warehouse.stocktakes.products-for');
            Route::post('/raktarozas/leltar', [StocktakeController::class, 'store'])->name('warehouse.stocktakes.store');
            Route::get('/raktarozas/leltar/{id}', [StocktakeController::class, 'show'])->whereNumber('id')->name('warehouse.stocktakes.show');
            Route::get('/raktarozas/leltar/{id}/pdf', [StocktakeController::class, 'pdf'])->whereNumber('id')->name('warehouse.stocktakes.pdf');
            Route::put('/raktarozas/leltar/{id}', [StocktakeController::class, 'update'])->whereNumber('id')->name('warehouse.stocktakes.update');
            Route::delete('/raktarozas/leltar/{id}', [StocktakeController::class, 'destroy'])->whereNumber('id')->name('warehouse.stocktakes.destroy');

            // Címkék
            Route::get('/cimkek', [TagController::class, 'index'])->name('tags.index');
            Route::get('/cimkek/data', [TagController::class, 'data'])->name('tags.data');
            Route::post('/cimkek', [TagController::class, 'store'])->name('tags.store');
            Route::put('cimkek/{id}', [TagController::class, 'update'])->name('tags.update');
            Route::delete('/cimkek/{id}', [TagController::class, 'destroy'])->name('tags.destroy');

            // Statisztika
            Route::get('/statisztika/keresett-termekek', [StatController::class, 'searchedProducts'])->name('stats.searched_products');
            Route::get('/statisztika/keresett-termekek/data', [StatController::class, 'searchedProductsData'])->name('stats.searched_products.data');
            Route::get('/statisztika/megnezett-termekek', [StatController::class, 'watchedProducts'])->name('stats.watched_products');
            Route::get('/statisztika/megnezett-termekek/data', [StatController::class, 'watchedProductsData'])->name('stats.watched_products.data');
            Route::get('/statisztika/admin-tevekenysegek', [StatController::class, 'adminLogs'])->name('stats.admin_logs');
            Route::get('/statisztika/admin-tevekenysegek/data', [StatController::class, 'adminLogsData'])->name('stats.admin_logs.data');
            Route::get('/statisztika/laravel-logok', [LaravelLogController::class, 'index'])->name('stats.laravel_logs');
            Route::get('/statisztika/vasarolt-termekek', [StatController::class, 'purchasedProducts'])->name('stats.purchased_products');
            Route::get('/statisztika/vasarolt-termekek/data', [StatController::class, 'purchasedProductsData'])->name('stats.purchased_products.data');
            Route::get('/statisztika/szerelesek', [StatController::class, 'installations'])->name('stats.installations');
            Route::get('/statisztika/szerelesek/data', [StatController::class, 'installationsData'])->name('stats.installations.data');

            Route::get('/statisztika/szerzodesek-termekek', [ContractProductsReportController::class, 'index'])->name('stats.contract_products');
            Route::get('/statisztika/szerzodesek-termekek/data', [ContractProductsReportController::class, 'data'])->name('stats.contract_products.data');

            Route::get('/statisztika/termek-db-dolgozonkent', [WorksheetProductsByWorkerReportController::class, 'index'])->name('stats.worksheet_products_by_worker');
            Route::get('/statisztika/termek-db-dolgozonkent/data', [WorksheetProductsByWorkerReportController::class, 'data'])->name('stats.worksheet_products_by_worker.data');
            Route::get('/statisztika/termek-db-dolgozonkent/data-by-month', [WorksheetProductsByWorkerReportController::class, 'dataByMonth'])->name('stats.worksheet_products_by_worker.data_by_month');

            Route::get('/statisztika/lead-konverzio', [LeadConversionReportController::class, 'index'])->name('stats.lead_conversion');
            Route::get('/statisztika/lead-konverzio/data', [LeadConversionReportController::class, 'data'])->name('stats.lead_conversion.data');

            Route::get('/statisztika/szenzorok', [SensorReportController::class, 'index'])->name('stats.sensors');
            Route::get('/statisztika/szenzorok/{deviceId}', [SensorReportController::class, 'show'])->name('stats.sensors.device');
            Route::get('/statisztika/szenzorok/{deviceId}/day', [SensorReportController::class, 'day'])->name('stats.sensors.device.day');


            /* Bizonylatok */

            // Kimenő számlák
            Route::get('/bizonylatok/kimeno-szamlak', [SalesInvoiceController::class, 'index'])->name('documents.sales-invoices.index');
            Route::get('/bizonylatok/kimeno-szamlak/data', [SalesInvoiceController::class, 'data'])->name('documents.sales-invoices.data');
            Route::get('/bizonylatok/kimeno-szamlak/export', [SalesInvoiceController::class, 'export'])->name('documents.sales-invoices.export');
            Route::get('/bizonylatok/kimeno-szamlak/{id}', [SalesInvoiceController::class, 'show'])->name('documents.sales-invoices.show');
            Route::get('/bizonylatok/kimeno-szamlak/{id}/pdf', [SalesInvoiceController::class, 'pdf'])->name('documents.sales-invoices.pdf');
            Route::post('/bizonylatok/kimeno-szamlak/{id}/storno', [SalesInvoiceController::class, 'storno'])->name('documents.sales-invoices.storno');
            Route::post('/bizonylatok/kimeno-szamlak/{id}/create-correction', [SalesInvoiceController::class, 'createCorrection'])->name('documents.sales-invoices.create-correction');
            Route::post('/bizonylatok/kimeno-szamlak/{id}/create-final', [SalesInvoiceController::class, 'createFinalFromPrepayment'])->name('documents.sales-invoices.create-final');
            Route::post('/bizonylatok/kimeno-szamlak/{id}/create-final-from-proforma', [SalesInvoiceController::class, 'createFinalFromProforma'])->name('documents.sales-invoices.create-final-from-proforma');
            Route::post('/bizonylatok/kimeno-szamlak', [SalesInvoiceController::class, 'store'])->name('documents.sales-invoices.store');
            Route::post('/bizonylatok/kimeno-szamlak/preview-invoice-pdf', [SalesInvoiceController::class, 'previewInvoicePdf'])->name('documents.sales-invoices.preview-invoice-pdf');
            Route::post('/bizonylatok/kimeno-szamlak/{id}/issue-invoice-pdf', [SalesInvoiceController::class, 'issueInvoicePdf'])->name('documents.sales-invoices.issue-invoice-pdf');
            Route::put('/bizonylatok/kimeno-szamlak/{id}', [SalesInvoiceController::class, 'update'])->name('documents.sales-invoices.update');
            Route::delete('/bizonylatok/kimeno-szamlak/{id}', [SalesInvoiceController::class, 'destroy'])->name('documents.sales-invoices.destroy');
            Route::get('/bizonylatok/kimeno-szamlak/payments/{id}', [SalesInvoiceController::class, 'payments'])->name('documents.sales-invoices.payments');
            Route::post('/bizonylatok/kimeno-szamlak/addpayments', [SalesInvoiceController::class, 'addPayment'])->name('documents.sales-invoices.add-payment');
            Route::delete('/bizonylatok/kimeno-szamlak/payments/{payment}', [SalesInvoiceController::class, 'deletePayment'])->name('documents.sales-invoices.delete-payment');

            // Szállítólevelek
            Route::get('/bizonylatok/szallitolevelek', [DeliveryNoteController::class, 'index'])->name('documents.delivery-notes.index');
            Route::get('/bizonylatok/szallitolevelek/data', [DeliveryNoteController::class, 'data'])->name('documents.delivery-notes.data');
            Route::post('/bizonylatok/szallitolevelek', [DeliveryNoteController::class, 'store'])->name('documents.delivery-notes.store');
            Route::get('/bizonylatok/szallitolevelek/{id}', [DeliveryNoteController::class, 'show'])->name('documents.delivery-notes.show');
            Route::get('/bizonylatok/szallitolevelek/{id}/pdf', [DeliveryNoteController::class, 'pdf'])->name('documents.delivery-notes.pdf');
            Route::put('/bizonylatok/szallitolevelek/{id}', [DeliveryNoteController::class, 'update'])->name('documents.delivery-notes.update');
            Route::post('/bizonylatok/szallitolevelek/preview-pdf', [DeliveryNoteController::class, 'previewPdf'])->name('documents.delivery-notes.preview-pdf');
            Route::post('/bizonylatok/szallitolevelek/{id}/issue-pdf', [DeliveryNoteController::class, 'issuePdf'])->name('documents.delivery-notes.issue-pdf');
            Route::delete('/bizonylatok/szallitolevelek/{id}', [DeliveryNoteController::class, 'destroy'])->name('documents.delivery-notes.destroy');

            // Bevételezések
            Route::get('/bizonylatok/bevetelezesek', [GoodsReceiptController::class, 'index'])->name('documents.goods-receipts.index');
            Route::get('/bizonylatok/bevetelezesek/data', [GoodsReceiptController::class, 'data'])->name('documents.goods-receipts.data');
            Route::post('/bizonylatok/bevetelezesek', [GoodsReceiptController::class, 'store'])->name('documents.goods-receipts.store');
            Route::get('/bizonylatok/bevetelezesek/{id}', [GoodsReceiptController::class, 'show'])->name('documents.goods-receipts.show');
            Route::get('/bizonylatok/bevetelezesek/{id}/pdf', [GoodsReceiptController::class, 'pdf'])->name('documents.goods-receipts.pdf');
            Route::put('/bizonylatok/bevetelezesek/{id}', [GoodsReceiptController::class, 'update'])->name('documents.goods-receipts.update');
            Route::post('/bizonylatok/bevetelezesek/preview-pdf', [GoodsReceiptController::class, 'previewPdf'])->name('documents.goods-receipts.preview-pdf');
            Route::post('/bizonylatok/bevetelezesek/{id}/issue-pdf', [GoodsReceiptController::class, 'issuePdf'])->name('documents.goods-receipts.issue-pdf');
            Route::delete('/bizonylatok/bevetelezesek/{id}', [GoodsReceiptController::class, 'destroy'])->name('documents.goods-receipts.destroy');


            // Gyártók
            Route::get('/gyartok', [BrandController::class, 'index'])->name('brands.index');
            Route::get('/gyartok/data', [BrandController::class, 'data'])->name('brands.data');
            Route::post('/gyartok', [BrandController::class, 'store'])->name('brands.store');
            Route::put('gyartok/{id}', [BrandController::class, 'update'])->name('brands.update');
            Route::delete('/gyartok/{id}', [BrandController::class, 'destroy'])->name('brands.destroy');

            // Járműtörzs
            Route::get('/jarmuvek', [VehicleController::class, 'index'])->name('vehicles.index');
            Route::get('/jarmuvek/data', [VehicleController::class, 'data'])->name('vehicles.data');
            Route::post('/jarmuvek', [VehicleController::class, 'store'])->name('vehicles.store');
            Route::put('/jarmuvek/{id}', [VehicleController::class, 'update'])->name('vehicles.update');
            Route::delete('/jarmuvek/{id}', [VehicleController::class, 'destroy'])->name('vehicles.destroy');

            Route::get('/jarmuvek/{id}/events/data', [VehicleController::class, 'eventsData'])->name('vehicles.events.data');
            Route::get('/jarmuvek/{id}/timeline', [VehicleController::class, 'timeline'])->name('vehicles.timeline');
            Route::get('/jarmuvek/{id}/km-summary', [VehicleController::class, 'kmSummary'])->name('vehicles.km.summary');
            Route::post('/jarmuvek/{id}/events', [VehicleController::class, 'storeEvent'])->name('vehicles.events.store');
            Route::delete('/jarmuvek/{vehicleId}/events/{eventId}', [VehicleController::class, 'destroyEvent'])->name('vehicles.events.destroy');

            Route::get('/jarmuvek/km', [VehicleKmController::class, 'index'])->name('vehicles.km.entry');
            Route::post('/jarmuvek/km', [VehicleKmController::class, 'store'])->name('vehicles.km.store');

            /* Ügyvitel - Ügyfél folyamatok */

            // Ajánlatok
            Route::get('/ajanlatok', [OfferController::class, 'index'])->name('offers.index');
            Route::get('/ajanlatok/data', [OfferController::class, 'data'])->name('offers.data');
            Route::get('/ajanlatok/termekek/{id}', [OfferController::class, 'showProductsToOffer'])->name('offers.show_products_to_offer');
            Route::post('/ajanlatok', [OfferController::class, 'store'])->name('offers.store');
            Route::post('/ajanlatok/preview-pdf', [OfferController::class, 'previewPdf'])->name('offers.preview-pdf');
            Route::delete('/ajanlatok/{id}', [OfferController::class, 'destroy'])->name('offers.destroy');
            Route::get('/ajanlatok/ajanlat-termekek', [OfferController::class, 'fetchWithCategories'])->name('offers.list-with-categories');

            // Partner ajánlatok (webshop partnerek)
            Route::get('/partner-ajanlatok', [AdminPartnerOfferController::class, 'index'])->name('partner-offers.index');
            Route::get('/partner-ajanlatok/data', [AdminPartnerOfferController::class, 'data'])->name('partner-offers.data');
            Route::get('/partner-ajanlatok/{id}', [AdminPartnerOfferController::class, 'show'])->name('partner-offers.show');
            Route::get('/partner-ajanlatok/{id}/pdf', [AdminPartnerOfferController::class, 'pdf'])->name('partner-offers.pdf');
            Route::get('/partner-ajanlatok/{id}/pdf-inline', [AdminPartnerOfferController::class, 'pdfInline'])->name('partner-offers.pdf-inline');

            // Szerződések
            Route::get('/szerzodesek', [ContractController::class, 'index'])->name('contracts.index');
            Route::get('/szerzodesek/data', [ContractController::class, 'data'])->name('contracts.data');
            Route::get('/szerzodesek/verzio/{id}', [ContractController::class, 'getVersionJson'])->name('contracts.version.json');
            //Route::get('/contracts/create', [ContractController::class, 'create'])->name('contracts.create');
            Route::post('/szerzodesek', [ContractController::class, 'store'])->name('contracts.store');
            Route::post('/szerzodesek/{id}/deposit-transfer-flag/reset', [ContractController::class, 'resetDepositTransferFlag'])->name('contracts.deposit_transfer_flag.reset');
            Route::get('/szerzodesek/v1', function () {
                return view('pdf.contract_v1');
            })->name('contracts.create_v1');
            Route::get('/szerzodesek/szerzodes-termekek', [ContractController::class, 'fetchWithCategories'])->name('contracts.list-with-categories');
            Route::get('/szerzodesek/termekek/{id}', [ContractController::class, 'showProductsToContract'])->name('contracts.show_products_to_contracts');
            Route::delete('/szerzodesek/{id}', [ContractController::class, 'destroy'])->name('contracts.destroy');

            // Munkalapok
            Route::get('/munkalapok', [WorksheetController::class, 'index'])->name('worksheets.index');
            Route::get('/munkalapok/data', [WorksheetController::class, 'data'])->name('worksheets.data');
            Route::get('/munkalapok/byweek', [WorksheetController::class, 'getDataToCalendarByWeek'])->name('worksheets.byweek'); // nem csak worksheets
            Route::get('/munkalapok/clientid-fix', [WorksheetController::class, 'clientIdFix'])->name('worksheets.clientid-fix');
            Route::post('/munkalapok/clientid-fix/apply', [WorksheetController::class, 'clientIdFixApply'])->name('worksheets.clientid-fix.apply');
            Route::post('/munkalapok/update-orderdate', [WorksheetController::class, 'updateItemDateAndOrder'])->name('worksheets.update.order-date'); // nem csak worksheets
            Route::put('/munkalapok/{id}', [WorksheetController::class, 'update'])->name('worksheets.update');
            Route::post('/munkalapok', [WorksheetController::class, 'store'])->name('worksheet.store');
            Route::get('/munkalapok/munkalap-termekek', [WorksheetController::class, 'fetchWithCategories'])->name('worksheets.list-with-categories');
            Route::get('/munkalapok/adatok/{id}', [WorksheetController::class, 'showDataToWorksheet'])->name('worksheets.show_data_to_worksheet');
            Route::get('/munkalapok/{id}/szamlak', [WorksheetController::class, 'availableInvoices'])->name('worksheets.available-invoices');
            Route::post('/munkalapok/{id}/szamlak', [WorksheetController::class, 'attachInvoice'])->name('worksheets.attach-invoice');
            Route::delete('/munkalapok/{id}/szamlak/{invoiceId}', [WorksheetController::class, 'detachInvoice'])->name('worksheets.detach-invoice');
            Route::delete('/munkalapok/delete-photo', [WorksheetController::class, 'deleteWorksheetPhoto'])->name('worksheets.delete-photo');
            Route::delete('/munkalap-torlese/{id}', [WorksheetController::class, 'destroy'])->name('worksheets.destroy');

            // Készpénz tételek
            Route::get('/ugyvitel/keszpenz', [CashReceiptController::class, 'index'])->name('cash-receipts.index');
            Route::post('/ugyvitel/keszpenz/simple-data', [CashReceiptController::class, 'dataSimple'])->name('cash-receipts.data-simple.post');
            Route::post('/ugyvitel/keszpenz', [CashReceiptController::class, 'store'])->name('cash-receipts.store');
            Route::patch('/ugyvitel/keszpenz/{receipt}', [CashReceiptController::class, 'update'])->name('cash-receipts.update');
            Route::post('/ugyvitel/keszpenz/{receipt}/nyugtazas', [CashReceiptController::class, 'acknowledge'])->name('cash-receipts.acknowledge');
            Route::post('/ugyvitel/keszpenz/nyugtazas-tomeges', [CashReceiptController::class, 'bulkAcknowledge'])->name('cash-receipts.bulk-acknowledge');

            // Időpontfoglalások
            Route::get('/idopontfoglalasok', [AppointmentController::class, 'index'])->name('appointments.index');
            Route::get('/idopontfoglalasok/data', [AppointmentController::class, 'data'])->name('appointments.data');
            Route::post('/idopontfoglalasok', [AppointmentController::class, 'store'])->name('appointments.store');
            Route::put('/idopontfoglalasok/{id}', [AppointmentController::class, 'update'])->name('appointments.update');
            Route::get('/idopontfoglalasok/{id}', [AppointmentController::class, 'show'])->name('appointments.show');
            Route::delete('/idopontfoglalasok/delete-photo', [AppointmentController::class, 'deleteAppointmentPhoto'])->name('appointments.delete_appointment_photo');
            Route::delete('/idopontfoglalasok/{id}', [AppointmentController::class, 'destroy'])->name('appointments.destroy');

            // Dokumentumok
            Route::get('/dokumentumok', [DocumentController::class, 'index'])->name('documents.index');
            Route::get('/dokumentumok/data', [DocumentController::class, 'data'])->name('documents.data');
            Route::post('/dokumentumok', [DocumentController::class, 'store'])->name('documents.store');
            Route::get('/dokumentumok/{id}', [DocumentController::class, 'show'])->name('documents.show');
            Route::put('/dokumentumok/{id}', [DocumentController::class, 'update'])->name('documents.update');
            Route::delete('/dokumentumok/{id}', [DocumentController::class, 'destroy'])->name('documents.destroy');
            Route::get('/dokumentumok/{id}/letoltes', [DocumentController::class, 'download'])->name('documents.download');

            // Érdeklődők
            Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
            Route::get('/leads/data', [LeadController::class, 'data'])->name('leads.data');
            Route::get('/leads/search', [LeadController::class, 'search'])->name('leads.search');
            Route::get('/leads/{id}', [LeadController::class, 'show'])->name('leads.show');
            Route::post('/leads/{id}', [LeadController::class, 'update'])->name('leads.update');
            Route::delete('/leads/{id}', [LeadController::class, 'destroy'])->name('leads.destroy');
            Route::post('/leads/{id}/reset-viewed', [LeadController::class, 'resetViewed'])->name('leads.reset-viewed');

            // Ügyfelek
            Route::get('/ugyfelek', [ClientController::class, 'index'])->name('clients.index');
            Route::get('/ugyfelek/kereses', [ClientController::class, 'search'])->name('clients.search');
            Route::get('/bizonylatok/partner-kereses', [PartnerSearchController::class, 'search'])->name('documents.partner-search');
            Route::get('/bizonylatok/adozo-kereses', [PartnerSearchController::class, 'taxpayer'])->name('documents.taxpayer-search');
            Route::post('/bizonylatok/partner-cim', [PartnerSearchController::class, 'saveAddress'])->name('documents.partner-address.save');
            Route::get('/ugyfelek/check-email', [ClientController::class, 'checkEmail'])->name('clients.check-email');
            Route::get('/ugyfelek/data', [ClientController::class, 'data'])->name('clients.data');
            Route::get('/ugyfelek/{id}/timeline', [ClientController::class, 'timeline'])->name('clients.timeline');
            Route::post('/ugyfelek/bulk-email', [ClientController::class, 'bulkEmail'])->name('clients.bulk-email');
            Route::post('/ugyfelek', [ClientController::class, 'store'])->name('clients.store');
            Route::put('/ugyfelek/{id}', [ClientController::class, 'update'])->name('clients.update');
            Route::delete('/ugyfelek/{id}', [ClientController::class, 'destroy'])->name('clients.destroy');

            Route::get('/ugyfelek/{id}/emlekeztetok', [ClientController::class, 'reminders'])->name('clients.reminders.index');
            Route::post('/ugyfelek/{id}/emlekeztetok', [ClientController::class, 'storeReminder'])->name('clients.reminders.store');
            Route::post('/ugyfelek/emlekeztetok/{reminderId}/nyugtazas', [ClientController::class, 'acceptReminder'])->name('clients.reminders.accept');

            // Tömeges e-mail küldés
            Route::get('/tomeges-email', [BulkEmailController::class, 'index'])->name('bulk-emails.index');
            Route::post('/tomeges-email/recipients', [BulkEmailController::class, 'recipients'])->name('bulk-emails.recipients');
            Route::post('/tomeges-email', [BulkEmailController::class, 'send'])->name('bulk-emails.send');

            Route::get('/ugyfelek/{id}/cimek', [ClientController::class, 'addresses'])->name('clients.addresses.index');
            Route::post('/ugyfelek/{id}/cimek', [ClientController::class, 'storeAddress'])->name('clients.addresses.store');
            Route::put('/ugyfelek/cimek/{addressId}', [ClientController::class, 'updateAddress'])->name('clients.addresses.update');
            Route::delete('/ugyfelek/cimek/{addressId}', [ClientController::class, 'destroyAddress'])->name('clients.addresses.destroy');

            // E-mail automatizációk beállítása
            Route::get('/automatizacio', [AutomatedEmailController::class, 'index'])->name('automated-emails.index');
            Route::get('/automatizacio/data', [AutomatedEmailController::class, 'data'])->name('automated-emails.data');
            Route::post('/automatizacio', [AutomatedEmailController::class, 'store'])->name('automated-emails.store');
            Route::put('/automatizacio/{id}', [AutomatedEmailController::class, 'update'])->name('automated-emails.update');
            Route::delete('/automatizacio/{id}', [AutomatedEmailController::class, 'destroy'])->name('automated-emails.destroy');
            Route::get('/automatizacio/history/{email}/{template}', [AutomatedEmailController::class, 'history'])->name('automated-emails.history');
            Route::get('automatizacio/history-body/{id}', [AutomatedEmailController::class, 'viewHistoryBody'])->name('automated-emails.history_body');
            Route::post('/automatizacio/resend/{id}', [AutomatedEmailController::class, 'resend'])->name('automated-emails.resend');

            /* Beállítások - Webshop */

            // Általános
            Route::get('/beallitasok/altalanos', [BasicDataController::class, 'index'])->name('settings.general.index');
            Route::get('/beallitasok/altalanos/data', [BasicDataController::class, 'data'])->name('settings.general.data');
            Route::put('/beallitasok/altalanos/{id}', [BasicDataController::class, 'update'])->name('settings.general.update');

            // Média
            Route::get('/beallitasok/media', [BasicMediaController::class, 'index'])->name('settings.media.index');
            Route::get('/beallitasok/media/data', [BasicMediaController::class, 'data'])->name('settings.media.data');
            Route::post('/beallitasok/media', [BasicMediaController::class, 'store'])->name('settings.media.store');
            Route::put('/beallitasok/media/{id}', [BasicMediaController::class, 'update'])->name('settings.media.update');
            Route::delete('/beallitasok/media/{id}', [BasicMediaController::class, 'destroy'])->name('settings.media.destroy');

            // Rendszer - Felhasználók
            Route::get('/fetch-felhasznalok', [UserController::class, 'fetchUsers'])->name('settings.users.fetch');
            Route::get('/felhasznalok', [UserController::class, 'index'])->name('settings.users.index');
            Route::get('/felhasznalo/{id}', [UserController::class, 'fetchWithPermissions'])->name('settings.users.fetch');
            Route::get('/felhasznalok/data', [UserController::class, 'data'])->name('settings.users.data');
            Route::get('/felhasznalok/roles', [UserController::class, 'getRoles'])->name('settings.users.roles');
            Route::get('/felhasznalok/permissions', [UserController::class, 'getPermissions'])->name('settings.users.permissions');
            Route::post('/felhasznalok', [UserController::class, 'store'])->name('settings.users.store');
            Route::put('/felhasznalok/{id}', [UserController::class, 'update'])->name('settings.users.update');
            Route::delete('/felhasznalok/{id}', [UserController::class, 'destroy'])->name('settings.users.destroy');

            // Blog
            Route::get('/blog', [BlogsController::class, 'index'])->name('blog.index');
            Route::get('/blog/data', [BlogsController::class, 'data'])->name('blog.data');
            Route::get('/blog/fetch/{id}', [BlogsController::class, 'fetch'])->name('blog.fetch');
            Route::post('/blog', [BlogsController::class, 'store'])->name('blog.store');
            Route::put('/blog/{id}', [BlogsController::class, 'update'])->name('blog.update');
            Route::delete('/blog/delete-photo', [BlogsController::class, 'deleteBlogPhoto'])->name('blog.delete-photo');
            Route::delete('/blog/{id}', [BlogsController::class, 'destroy'])->name('blog.destroy');


            // Letöltések

            Route::get('/letoltesek', [DownloadsController::class, 'index'])->name('settings.downloads.index');
            Route::get('/letoltesek/data', [DownloadsController::class, 'data'])->name('settings.downloads.data');
            Route::post('/letoltesek', [DownloadsController::class, 'store'])->name('settings.downloads.store');
            Route::put('/letoltesek/{id}', [DownloadsController::class, 'update'])->name('settings.downloads.update');
            Route::delete('/letoltesek/{id}', [DownloadsController::class, 'destroy'])->name('settings.downloads.destroy');

            // Szabályzatok

            Route::get('/szabalyzatok', [RegulationController::class, 'index'])->name('settings.regulations.index');
            Route::get('/szabalyzatok/data', [RegulationController::class, 'data'])->name('settings.regulations.data');
            Route::post('/szabalyzatok', [RegulationController::class, 'store'])->name('settings.regulations.store');
            Route::put('/szabalyzatok/{id}', [RegulationController::class, 'update'])->name('settings.regulations.update');
            Route::delete('/szabalyzatok/{id}', [RegulationController::class, 'destroy'])->name('settings.regulations.destroy');

            // Telephelyek

            Route::get('/telephelyek', [CompanySiteController::class, 'index'])->name('settings.sites.index');
            Route::get('/telephelyek/data', [CompanySiteController::class, 'data'])->name('settings.sites.data');
            Route::post('/telephelyek', [CompanySiteController::class, 'store'])->name('settings.sites.store');
            Route::put('/telephelyek/{id}', [CompanySiteController::class, 'update'])->name('settings.sites.update');
            Route::delete('/telephelyek/{id}', [CompanySiteController::class, 'destroy'])->name('settings.sites.destroy');

            // Cégek

            Route::get('/cegek', [CompanyController::class, 'index'])->name('settings.companies.index');
            Route::get('/cegek/data', [CompanyController::class, 'data'])->name('settings.companies.data');
            Route::post('/cegek', [CompanyController::class, 'store'])->name('settings.companies.store');
            Route::put('/cegek/{id}', [CompanyController::class, 'update'])->name('settings.companies.update');
            Route::delete('/cegek/{id}', [CompanyController::class, 'destroy'])->name('settings.companies.destroy');

            // Munkatársak

            Route::get('/munkatarsak', [EmployeeController::class, 'index'])->name('settings.employees.index');
            Route::get('/munkatarsak/data', [EmployeeController::class, 'data'])->name('settings.employees.data');
            Route::post('/munkatarsak', [EmployeeController::class, 'store'])->name('settings.employees.store');
            Route::put('/munkatarsak/{id}', [EmployeeController::class, 'update'])->name('settings.employees.update');
            Route::delete('/munkatarsak/{id}', [EmployeeController::class, 'destroy'])->name('settings.employees.destroy');


            /* Beállítások - Rendelés */

            //Szállítási módok configból

            Route::get('/szallitasi-modok', [ShippingMethodController::class, 'index'])->name('shipping-methods.index');

            //Fizetési módok configból

            Route::get('/fizetesi-modok', [PaymentMethodController::class, 'index'])->name('payment-methods.index');

            //Raktári állapotok configból

            Route::get('/raktari-allapotok', [StockStatusesController::class, 'index'])->name('stock-statuses.index');

            //Rendelési állapotok configból

            Route::get('/rendelesi-allapotok', [OrderStatusesController::class, 'index'])->name('order-statuses.index');

            /* Beállítások - Pénzügyi beállítások */

            // Adó osztályok
            Route::get('/beallitasok/ado-osztalyok', [TaxCategoryController::class, 'index'])->name('tax-categories.index');
            Route::get('/beallitasok/ado-osztalyok/data', [TaxCategoryController::class, 'data'])->name('tax-categories.data');
            Route::post('/beallitasok/ado-osztalyok', [TaxCategoryController::class, 'store'])->name('tax-categories.store');
            Route::put('/beallitasok/ado-osztalyok/{tax}', [TaxCategoryController::class, 'update'])->name('tax-categories.update');
            Route::delete('/beallitasok/ado-osztalyok/{tax}', [TaxCategoryController::class, 'destroy'])->name('tax-categories.destroy');

            // Elégedettségi kérdőívek
            Route::get('/ugyvitel/elejedettsegi-kerdoivek', [SatisfactionSurveyController::class, 'index'])->name('satisfaction-surveys.index');
            Route::get('/ugyvitel/elejedettsegi-kerdoivek/data', [SatisfactionSurveyController::class, 'data'])->name('satisfaction-surveys.data');
            Route::post('/ugyvitel/elejedettsegi-kerdoivek', [SatisfactionSurveyController::class, 'store'])->name('satisfaction-surveys.store');
            Route::get('/ugyvitel/elejedettsegi-kerdoivek/{satisfactionSurvey}/szerkesztes', [SatisfactionSurveyController::class, 'edit'])->name('satisfaction-surveys.edit');
            Route::get('/ugyvitel/elejedettsegi-kerdoivek/{satisfactionSurvey}/valaszok', [SatisfactionSurveyController::class, 'responses'])->name('satisfaction-surveys.responses');
            Route::put('/ugyvitel/elejedettsegi-kerdoivek/{satisfactionSurvey}', [SatisfactionSurveyController::class, 'update'])->name('satisfaction-surveys.update');
            Route::delete('/ugyvitel/elejedettsegi-kerdoivek/{satisfactionSurvey}', [SatisfactionSurveyController::class, 'destroy'])->name('satisfaction-surveys.destroy');
            Route::post('/ugyvitel/elejedettsegi-kerdoivek/{satisfactionSurvey}/kerdesek', [SatisfactionSurveyController::class, 'storeQuestion'])->name('satisfaction-surveys.questions.store');
            Route::put('/ugyvitel/elejedettsegi-kerdoivek/{satisfactionSurvey}/kerdesek/{question}', [SatisfactionSurveyController::class, 'updateQuestion'])->name('satisfaction-surveys.questions.update');
            Route::delete('/ugyvitel/elejedettsegi-kerdoivek/{satisfactionSurvey}/kerdesek/{question}', [SatisfactionSurveyController::class, 'destroyQuestion'])->name('satisfaction-surveys.questions.destroy');
            Route::post('/ugyvitel/elejedettsegi-kerdoivek/{satisfactionSurvey}/kerdesek/sorrend', [SatisfactionSurveyController::class, 'reorderQuestions'])->name('satisfaction-surveys.questions.reorder');

            Route::get('/beallitasok/mertekegysegek', [UnitController::class, 'index'])->name('units.index');
            Route::get('/beallitasok/mertekegysegek/data', [UnitController::class, 'data'])->name('units.data');
            Route::post('/beallitasok/mertekegysegek', [UnitController::class, 'store'])->name('units.store');
            Route::put('/beallitasok/mertekegysegek/{unit}', [UnitController::class, 'update'])->name('units.update');
            Route::delete('/beallitasok/mertekegysegek/{unit}', [UnitController::class, 'destroy'])->name('units.destroy');

            // Promóciók
            Route::get('/beallitasok/promociok', [PromotionController::class, 'index'])->name('promotions.index');
            Route::get('/beallitasok/promociok/data', [PromotionController::class, 'data'])->name('promotions.data');
            Route::post('/beallitasok/promociok', [PromotionController::class, 'store'])->name('promotions.store');
            Route::put('/beallitasok/promociok/{promotion}', [PromotionController::class, 'update'])->name('promotions.update');
            Route::delete('/beallitasok/promociok/{promotion}', [PromotionController::class, 'destroy'])->name('promotions.destroy');
            Route::get('/beallitasok/promociok/{promotion}/kuponok', [PromotionController::class, 'coupons'])->name('promotions.coupons');
            Route::post('/beallitasok/promociok/{promotion}/kuponok-generalas', [PromotionController::class, 'generateCoupons'])->name('promotions.coupons.generate');
            Route::post('/beallitasok/promociok/kupon/{coupon}/felhasznalas', [PromotionController::class, 'useCoupon'])->name('promotions.coupons.use');
            Route::post('/beallitasok/promociok/kupon/{coupon}/hasznalat', [PromotionController::class, 'toggleCouponUsed'])->name('promotions.coupons.used');

            // A még meg nem tekintett rekordok lekérése
            Route::get('/beallitasok/uj-adatok', [BasicDataController::class, 'getNewRecords'])->name('settings.new_records');
            Route::post('/beallitasok/uj-adatok/megtekintes', [BasicDataController::class, 'markAsViewed'])->name('settings.mark_as_viewed');

            /* Fájlok elérése */

            // Ajánlatok PDF fájlok elérése
            Route::get('offers/{filename}', function ($filename) {
                $path = storage_path('app/private/offers/' . $filename);

                if (!file_exists($path)) {
                    abort(404);
                }

                return response()->file($path, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="' . $filename . '"'
                ]);
            })->name('offer.pdf');

            // Szerződések PDF fájlok elérése
            Route::get('contracts/{filename}', function ($filename) {
                $path = storage_path('app/private/contracts/' . $filename);

                if (!file_exists($path)) {
                    abort(404);
                }

                return response()->file($path, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="' . $filename . '"'
                ]);
            })->name('contract.pdf');

            // Aláírások
            Route::get('/szerzodes/alairas/{filename}', function ($filename) {
                $path = storage_path("app/private/signatures/{$filename}");

                if (!file_exists($path)) {
                    abort(404);
                }

                return response()->file($path);
            })->name('contract.signature');

            // Munkalapképek
            Route::get('/worksheets/{path}', function ($path) {
                $path = storage_path("app/private/worksheet_images/{$path}");

                if (!file_exists($path)) {
                    abort(404);
                }

                return response()->file($path);
            })->where('path', '.*')->name('worksheets.image');

            // Időpontfoglalás csatolmányok
            Route::get('/appointment-photos/{filename}', function ($filename) {
                $path = storage_path("app/private/appointment_images/{$filename}");

                if (!file_exists($path)) {
                    abort(404);
                }

                return response()->file($path);
            })->name('appointments.image');
        });
    });

    Route::get('/bejelentkezes', [ShopCustomerController::class, 'showLoginForm'])->name('login');
    Route::post('/bejelentkezes', [ShopCustomerController::class, 'login'])->middleware('throttle:5,1');
    Route::get('/kijelentkezes', [ShopCustomerController::class, 'logout'])->name('logout');
    Route::post('/elfelejtett-jelszo', [ShopCustomerController::class, 'passwordReset'])->name('password.reset')->middleware('throttle:5,1');
    Route::get('/regisztracio', [ShopCustomerController::class, 'showRegistrationForm'])->name('registration');
    Route::post('/regisztracio', [ShopCustomerController::class, 'register'])->middleware('throttle:5,1');
    Route::get('/regisztracio/sikeres', [ShopCustomerController::class, 'registerSuccess'])->name('customer.register.success');

    Route::get('/elfelejtett-jelszo', [ShopCustomerController::class, 'showPasswordRequestForm'])->name('password.request');

    // E-mail küldés
    Route::post('password/email', [ShopCustomerController::class, 'sendResetLinkEmail'])->name('password.email')->middleware('throttle:3,1');

    // Új jelszó űrlap tokennel
    Route::get('elfelejtett-jelszo/{token}', [ShopCustomerController::class, 'showResetForm'])->name('password.reset');

    // Új jelszó mentése
    Route::post('elfelejtett-jelszo/reset', [ShopCustomerController::class, 'passwordReset'])->name('password.update')->middleware('throttle:5,1');

    Route::get('/kereses', [PagesController::class, 'search'])->name('search');
    Route::get('/kereses/autocomplete', [PagesController::class, 'searchAutocomplete'])->name('search.autocomplete');

    Route::get('/', [PagesController::class, 'index'])->name('index');
    Route::get('/rolunk', [PagesController::class, 'about'])->name('about');
    Route::get('/kapcsolat', [PagesController::class, 'contact'])->name('contact');
    Route::get('/ginop-plusz', [PagesController::class, 'ginopplusz'])->name('ginopplusz');


    Route::get('/karacsonyi-promocio', [PagesController::class, 'promotion'])
        ->defaults('slug', 'karacsonyi-promocio')
        ->name('promotion.page');
    Route::post('/karacsonyi-promocio/jelentkezes', [PagesController::class, 'promotionApply'])->name('promotion.apply')->middleware('throttle:5,1');
    Route::get('/promocio/{slug}', [PagesController::class, 'promotion'])->name('promotion.show');
    Route::post('/idopontfoglalas', [PagesController::class, 'addAppointment'])->name('appointment.post')->middleware('throttle:5,1');
    Route::post('/ajanlatkeres', [PagesController::class, 'addOffer'])->name('offer.post')->middleware('throttle:5,1');

    Route::get('/letoltesek', [PagesController::class, 'downloads'])->name('downloads');
    Route::get('/blog', [PagesController::class, 'blog'])->name('blog');
    Route::get('/blog/{slug}', [PagesController::class, 'blogPost'])->name('blog.post');

    // Elégedettségi kérdőívek
    Route::get('/kerdoiv', [ShopSatisfactionSurveyController::class, 'index'])->name('satisfaction-surveys.index');
    Route::get('/kerdoiv/{satisfactionSurvey}', [ShopSatisfactionSurveyController::class, 'show'])->name('satisfaction-surveys.show');
    Route::post('/kerdoiv/{satisfactionSurvey}', [ShopSatisfactionSurveyController::class, 'store'])->name('satisfaction-surveys.store');

    // Új feliratkozás
    Route::post('/newsletter/add', [PagesController::class, 'newSubscription'])->name('new_subscription')->middleware('throttle:5,1');

    // Írjon nekünk
    Route::post('/contact/add', [PagesController::class, 'newContactForm'])->name('new_contact_form')->middleware('throttle:5,1');

    Route::middleware(['auth:customer'])->group(function () {
        // Kosár
        Route::get('/kosar', [CartController::class, 'index'])->name('cart');
        Route::post('/kosar/hozzaadas', [CartController::class, 'add']);
        Route::get('/kosar/osszesito', [CartController::class, 'fetchSummary'])->name('cart.summary');
        Route::post('/kosar/torles', [CartController::class, 'removeItemFromCart'])->name('cart.item.delete');
        Route::post('/kosar/mennyiseg-valtoztatas', [CartController::class, 'changeItemQty'])->name('cart.item.change_qty');

        // Rendelések
        Route::get('/rendelesek', [ShopCustomerController::class, 'orders'])->name('customer.orders');
        Route::get('/rendelesek/{id}', [ShopCustomerController::class, 'orderShow'])->name('customer.order.show');
        Route::get('/rendelesek/{id}/szamla', [ShopCustomerController::class, 'orderInvoicePdf'])->name('customer.order.invoice_pdf');

        // Vásárló profilja
        Route::get('/profil', [ShopCustomerController::class, 'profile'])->name('customer.profile');
        Route::post('/profil', [ShopCustomerController::class, 'profileUpdate'])->name('customer.profile.update');

        // Fizetés újrapróbálása
        Route::get('/rendelesek/fizetes-ujraproba/{id}', [ShopCustomerController::class, 'retryPayment'])->name('customer.order.retry_payment');
        Route::post('/rendelesek/fizetes-ujraproba', [ShopCustomerController::class, 'processRetryPayment'])->name('customer.order.process_retry_payment');

        // Rendelés törlése
        Route::delete('/rendelesek/{id}', [ShopCustomerController::class, 'orderDestroy'])->name('customer.order.destroy');

        // E-mail küldés
        Route::post('/email/send', [ShopCustomerController::class, 'sendEmail'])->name('email.send');

        // Partner ajánlatkészítő
        Route::get('/partner/ajanlatok', [ShopPartnerOfferController::class, 'index'])->name('partner.offers.index');
        Route::get('/partner/ajanlatok/uj', [ShopPartnerOfferController::class, 'create'])->name('partner.offers.create');
        Route::post('/partner/ajanlatok', [ShopPartnerOfferController::class, 'store'])->name('partner.offers.store');
        Route::post('/partner/ajanlatok/preview-pdf', [ShopPartnerOfferController::class, 'previewPdf'])->name('partner.offers.preview-pdf');
        Route::get('/partner/ajanlatok/{id}/letoltes', [ShopPartnerOfferController::class, 'download'])->name('partner.offers.download');
        Route::delete('/partner/ajanlatok/{id}', [ShopPartnerOfferController::class, 'destroy'])->name('partner.offers.destroy');
        Route::get('/partner/ajanlat/termekek', [ShopPartnerOfferController::class, 'products'])->name('partner.offers.products');


        // Pénztár
        Route::get('/penztar', [CheckoutController::class, 'index'])->name('checkout');

        // Rendelés
        Route::post('/order', [OrderController::class, 'store'])->name('order.store');
        Route::get('/order/success/{order}', function (Order $order) {
            $order->loadMissing(['items.product.unit']);
            return view('pages.order_success', compact('order'));
        })->name('order.success');

    });



    Route::get('/termekek', [ProductController::class, 'index'])->name('products.index');
    Route::get('/termekek/{slugs}', [ProductController::class, 'resolve'])
        ->where('slugs', '^(?!admin).*$') // ne kezdődjön admin-nal
        ->name('products.resolve');
//});

// SimplePay hívja, amikor a fizetés megtörtént (rendelés mentése)
Route::post('/payment/simplepay/callback', [SimplePayController::class, 'callback'])
    ->name('simplepay.callback');

// SimplePay visszatérési oldal (ez már a felhasználó böngészőjében történik)
Route::get('/payment/simplepay/return', [SimplePayController::class, 'return'])->name('simplepay.return');

// SimplePay adattovábbítási nyilatkozat
Route::get('/payment/simplepay/adattovabbitasi-nyilatkozat', [SimplePayController::class, 'adattovabbitasi_nyilatkozat'])->name('simplepay.adattovabbitasi_nyilatkozat');










