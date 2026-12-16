<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Carbon\Carbon;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['id' => 1, 'name' => 'view-orders', 'label' => 'Rendelések megtekintése', 'group' => 'Rendelések'],
            ['id' => 3, 'name' => 'view-customers', 'label' => 'Vevők és partenerek megtekintése', 'group' => 'Vevők és partnerek'],
            ['id' => 4, 'name' => 'create-customer', 'label' => 'Vevő vagy partner létrehozása', 'group' => 'Vevők és partnerek'],
            ['id' => 5, 'name' => 'view-worksheets', 'label' => 'Munkalapok megtekintése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 6, 'name' => 'view-own-worksheets', 'label' => 'Csak a saját munkalapok megtekintése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 7, 'name' => 'edit-order', 'label' => 'Rendelés szerkesztése', 'group' => 'Rendelések'],
            ['id' => 8, 'name' => 'delete-order', 'label' => 'Rendelés törlése', 'group' => 'Rendelések'],
            ['id' => 9, 'name' => 'edit-customer', 'label' => 'Vevő vagy partner szerkesztése', 'group' => 'Vevők és partnerek'],
            ['id' => 10, 'name' => 'delete-customer', 'label' => 'Vevő vagy partner törlése', 'group' => 'Vevők és partnerek'],
            ['id' => 11, 'name' => 'view-products', 'label' => 'Termékek megtekintése', 'group' => 'Termékek'],
            ['id' => 12, 'name' => 'edit-product', 'label' => 'Termék szerkesztése', 'group' => 'Termékek'],
            ['id' => 13, 'name' => 'delete-product', 'label' => 'Termék törlése', 'group' => 'Termékek'],
            ['id' => 14, 'name' => 'create-product', 'label' => 'Termék létrehozása', 'group' => 'Termékek'],
            ['id' => 15, 'name' => 'view-categories', 'label' => 'Termékkategóriák megtekintése', 'group' => 'Termékek'],
            ['id' => 16, 'name' => 'edit-category', 'label' => 'Termékkategória szerkesztése', 'group' => 'Termékek'],
            ['id' => 17, 'name' => 'delete-category', 'label' => 'Termékkategória törlése', 'group' => 'Termékek'],
            ['id' => 18, 'name' => 'create-category', 'label' => 'Termékkategória létrehozása', 'group' => 'Termékek'],
            ['id' => 19, 'name' => 'view-attributes', 'label' => 'Egyedi tulajdonságok megtekintése', 'group' => 'Termékek'],
            ['id' => 20, 'name' => 'edit-attribute', 'label' => 'Egyedi tulajdonság szerkesztése', 'group' => 'Termékek'],
            ['id' => 21, 'name' => 'create-attribute', 'label' => 'Egyedi tulajdonság létrehozása', 'group' => 'Termékek'],
            ['id' => 22, 'name' => 'delete-attribute', 'label' => 'Egyedi tulajdonság törlése', 'group' => 'Termékek'],
            ['id' => 23, 'name' => 'view-tags', 'label' => 'Címkék megtekintése', 'group' => 'Termékek'],
            ['id' => 24, 'name' => 'create-tag', 'label' => 'Címke létrehozása', 'group' => 'Termékek'],
            ['id' => 25, 'name' => 'edit-tag', 'label' => 'Címke szerkesztése', 'group' => 'Termékek'],
            ['id' => 26, 'name' => 'delete-tag', 'label' => 'Címke törlése', 'group' => 'Termékek'],
            ['id' => 27, 'name' => 'view-brands', 'label' => 'Gyártók megtekintése', 'group' => 'Termékek'],
            ['id' => 28, 'name' => 'create-brand', 'label' => 'Gyártó létrehozása', 'group' => 'Termékek'],
            ['id' => 29, 'name' => 'edit-brand', 'label' => 'Gyártó szerkesztése', 'group' => 'Termékek'],
            ['id' => 30, 'name' => 'delete-brand', 'label' => 'Gyártó törlése', 'group' => 'Termékek'],

            ['id' => 168, 'name' => 'view-product-groups', 'label' => 'Termékcsoportok megtekintése', 'group' => 'Termékek'],
            ['id' => 169, 'name' => 'create-product-group', 'label' => 'Termékcsoport létrehozása', 'group' => 'Termékek'],
            ['id' => 170, 'name' => 'edit-product-group', 'label' => 'Termékcsoport szerkesztése', 'group' => 'Termékek'],
            ['id' => 171, 'name' => 'delete-product-group', 'label' => 'Termékcsoport törlése', 'group' => 'Termékek'],
            ['id' => 31, 'name' => 'view-taxes', 'label' => 'Adó osztályok megtekintése', 'group' => 'Webshop'],
            ['id' => 32, 'name' => 'edit-tax', 'label' => 'Adó osztály szerkesztése', 'group' => 'Webshop'],
            ['id' => 33, 'name' => 'create-tax', 'label' => 'Adó osztály létrehozása', 'group' => 'Webshop'],
            ['id' => 34, 'name' => 'delete-tax', 'label' => 'Adó osztály törlése', 'group' => 'Webshop'],

            ['id' => 122, 'name' => 'view-units', 'label' => 'Mértékegységek megtekintése', 'group' => 'Webshop'],
            ['id' => 123, 'name' => 'create-unit', 'label' => 'Mértékegység létrehozása', 'group' => 'Webshop'],
            ['id' => 124, 'name' => 'edit-unit', 'label' => 'Mértékegység szerkesztése', 'group' => 'Webshop'],
            ['id' => 125, 'name' => 'delete-unit', 'label' => 'Mértékegység törlése', 'group' => 'Webshop'],
            ['id' => 35, 'name' => 'view-downloads', 'label' => 'Letöltések megtekintése', 'group' => 'Tartalomkezelés'],
            ['id' => 36, 'name' => 'edit-download', 'label' => 'Letöltés szerkesztése', 'group' => 'Tartalomkezelés'],
            ['id' => 37, 'name' => 'create-download', 'label' => 'Letöltés létrehozása', 'group' => 'Tartalomkezelés'],
            ['id' => 38, 'name' => 'delete-download', 'label' => 'Letöltés törlése', 'group' => 'Tartalomkezelés'],
            ['id' => 39, 'name' => 'view-regulations', 'label' => 'Szabályzatok megtekintése', 'group' => 'Tartalomkezelés'],
            ['id' => 40, 'name' => 'create-regulation', 'label' => 'Szabályzat létrehozása', 'group' => 'Tartalomkezelés'],
            ['id' => 41, 'name' => 'edit-regulation', 'label' => 'Szabályzat szerkesztése', 'group' => 'Tartalomkezelés'],
            ['id' => 42, 'name' => 'delete-regulation', 'label' => 'Szabályzat törlése', 'group' => 'Tartalomkezelés'],
            ['id' => 43, 'name' => 'view-sites', 'label' => 'Telephelyek megtekintése', 'group' => 'Tartalomkezelés'],
            ['id' => 44, 'name' => 'edit-site', 'label' => 'Telephely szerkesztése', 'group' => 'Tartalomkezelés'],
            ['id' => 45, 'name' => 'create-site', 'label' => 'Telephely létrehozása', 'group' => 'Tartalomkezelés'],
            ['id' => 46, 'name' => 'delete-site', 'label' => 'Telephely törlése', 'group' => 'Tartalomkezelés'],
            ['id' => 47, 'name' => 'edit-settings', 'label' => 'Rendszer beállítások szerkesztése', 'group' => 'Rendszer'],
            ['id' => 48, 'name' => 'view-users', 'label' => 'Felhasználók megtekintése', 'group' => 'Rendszer'],
            ['id' => 49, 'name' => 'edit-user', 'label' => 'Felhasználó szerkesztése', 'group' => 'Rendszer'],
            ['id' => 50, 'name' => 'create-user', 'label' => 'Felhasználó létrehozása', 'group' => 'Rendszer'],
            ['id' => 51, 'name' => 'delete-user', 'label' => 'Felhasználó törlése', 'group' => 'Rendszer'],
            ['id' => 52, 'name' => 'view-blogs', 'label' => 'Blog bejegyzések megtekintése', 'group' => 'Tartalomkezelés'],
            ['id' => 53, 'name' => 'create-blog', 'label' => 'Blog bejegyzés létrehozása', 'group' => 'Tartalomkezelés'],
            ['id' => 54, 'name' => 'edit-blog', 'label' => 'Blog bejegyzés szerkesztése', 'group' => 'Tartalomkezelés'],
            ['id' => 55, 'name' => 'delete-blog', 'label' => 'Blog bejegyzés törlése', 'group' => 'Tartalomkezelés'],
            ['id' => 56, 'name' => 'create-worksheet', 'label' => 'Munkalap létrehozása', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 57, 'name' => 'edit-worksheet', 'label' => 'Munkalap szerkesztése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 58, 'name' => 'delete-worksheet', 'label' => 'Munkalap törlése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 59, 'name' => 'view-contracts', 'label' => 'Szerződések megtekintése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 60, 'name' => 'create-contract', 'label' => 'Szerződés létrehozása', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 61, 'name' => 'delete-contract', 'label' => 'Szerződés törlése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 62, 'name' => 'view-offers', 'label' => 'Ajánlatok megtekintése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 63, 'name' => 'create-offer', 'label' => 'Ajánlat létrehozása', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 64, 'name' => 'delete-offer', 'label' => 'Ajánlat törlése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 65, 'name' => 'view-appointments', 'label' => 'Időpontfoglalások megtekintése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 66, 'name' => 'create-appointment', 'label' => 'Időpontfoglalás létrehozása', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 67, 'name' => 'edit-appointment', 'label' => 'Időpontfoglalás szerkesztése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 68, 'name' => 'delete-appointment', 'label' => 'Időpontfoglalás törlése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 69, 'name' => 'view-searched-products', 'label' => 'Keresések megtekintése', 'group' => 'Jelentések - Webshop'],
            ['id' => 70, 'name' => 'view-viewed-products', 'label' => 'Megtekintett termékek megtekintése', 'group' => 'Jelentések - Webshop'],
            ['id' => 71, 'name' => 'view-admin-logs', 'label' => 'Admin tevékenységek megtekintése', 'group' => 'Jelentések - Általános'],
            ['id' => 72, 'name' => 'view-purchased-products', 'label' => 'Vásárolt termékek megtekintése', 'group' => 'Jelentések - Webshop'],
            ['id' => 73, 'name' => 'delete-worksheet-image', 'label' => 'Munkalap kép törlése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 74, 'name' => 'view-employees', 'label' => 'Munkatársak megtekintése', 'group' => 'Tartalomkezelés'],
            ['id' => 75, 'name' => 'edit-employee', 'label' => 'Munkatárs szerkesztése', 'group' => 'Tartalomkezelés'],
            ['id' => 76, 'name' => 'create-employee', 'label' => 'Munkatárs létrehozása', 'group' => 'Tartalomkezelés'],
            ['id' => 77, 'name' => 'delete-employee', 'label' => 'Munkatárs törlése', 'group' => 'Tartalomkezelés'],
            ['id' => 78, 'name' => 'view-settings', 'label' => 'Rendszer beállítások megtekintése', 'group' => 'Rendszer'],
            ['id' => 79, 'name' => 'view-media-settings', 'label' => 'Média beállítások megtekintése', 'group' => 'Tartalomkezelés'],
            ['id' => 80, 'name' => 'edit-media-settings', 'label' => 'Média beállítások szerkesztése', 'group' => 'Tartalomkezelés'],
            ['id' => 81, 'name' => 'edit-contract', 'label' => 'Szerződés szerkesztése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 82, 'name' => 'view-leads', 'label' => 'Érdeklődők megtekintése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 83, 'name' => 'edit-lead', 'label' => 'Érdeklődő szerkesztése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 84, 'name' => 'delete-lead', 'label' => 'Érdeklődő törlése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 85, 'name' => 'delete-automated-email', 'label' => 'E-mail automatizáció törlése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 86, 'name' => 'view-automated-emails', 'label' => 'E-mail automatizációk megtekintése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 87, 'name' => 'edit-automated-email', 'label' => 'E-mail automatizáció szerkesztése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 88, 'name' => 'create-automated-email', 'label' => 'E-mail automatizáció létrehozása', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 90, 'name' => 'view-installations', 'label' => 'Szerelések megtekintése', 'group' => 'Jelentések - Ügyviteli'],
            ['id' => 91, 'name' => 'view-sensor-reports', 'label' => 'Szenzor riportok megtekintése', 'group' => 'Jelentések - Szenzorok'],
            ['id' => 92, 'name' => 'view-laravel-logs', 'label' => 'Laravel logok', 'group' => 'Jelentések - Általános'],

            ['id' => 126, 'name' => 'view-lead-conversion-report', 'label' => 'Érdeklődő konverzió jelentés megtekintése', 'group' => 'Jelentések - Ügyviteli'],
            ['id' => 131, 'name' => 'view-worksheet-products-by-worker-report', 'label' => 'Termékmennyiségek', 'group' => 'Jelentések - Ügyviteli'],

            ['id' => 93, 'name' => 'view-clients', 'label' => 'Ügyfelek megtekintése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 94, 'name' => 'create-client', 'label' => 'Ügyfél létrehozása', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 95, 'name' => 'edit-client', 'label' => 'Ügyfél szerkesztése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 96, 'name' => 'delete-client', 'label' => 'Ügyfél törlése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 97, 'name' => 'view-own-contracts', 'label' => 'Saját szerződések megtekintése', 'group' => 'Ügyviteli folyamatok'],

            ['id' => 98, 'name' => 'view-vehicles', 'label' => 'Járműtörzs megtekintése', 'group' => 'Járművek'],
            ['id' => 99, 'name' => 'create-vehicle', 'label' => 'Jármű létrehozása', 'group' => 'Járművek'],
            ['id' => 100, 'name' => 'edit-vehicle', 'label' => 'Jármű szerkesztése', 'group' => 'Járművek'],
            ['id' => 101, 'name' => 'delete-vehicle', 'label' => 'Jármű törlése', 'group' => 'Járművek'],

            ['id' => 102, 'name' => 'view-vehicle-events', 'label' => 'Jármű események megtekintése', 'group' => 'Járművek'],
            ['id' => 103, 'name' => 'create-vehicle-event', 'label' => 'Jármű esemény rögzítése', 'group' => 'Járművek'],
            ['id' => 104, 'name' => 'delete-vehicle-event', 'label' => 'Jármű esemény törlése', 'group' => 'Járművek'],

            ['id' => 121, 'name' => 'select-contract-creator', 'label' => 'Szerződés létrehozójának megadása', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 122, 'name' => 'create-order', 'label' => 'Rendelés létrehozása', 'group' => 'Rendelések'],

            ['id' => 128, 'name' => 'view-cash-receipts', 'label' => 'Készpénz tételek megtekintése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 129, 'name' => 'ack-cash-receipt', 'label' => 'Készpénz tétel nyugtázása', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 130, 'name' => 'edit-cash-receipts', 'label' => 'Készpénz tételek szerkesztése', 'group' => 'Ügyviteli folyamatok'],

            ['id' => 132, 'name' => 'view-companies', 'label' => 'Cégek megtekintése', 'group' => 'Tartalomkezelés'],
            ['id' => 133, 'name' => 'create-company', 'label' => 'Cég létrehozása', 'group' => 'Tartalomkezelés'],
            ['id' => 134, 'name' => 'edit-company', 'label' => 'Cég szerkesztése', 'group' => 'Tartalomkezelés'],
            ['id' => 135, 'name' => 'delete-company', 'label' => 'Cég törlése', 'group' => 'Tartalomkezelés'],

            ['id' => 136, 'name' => 'view-sales-invoices', 'label' => 'Kimenő számlák megtekintése', 'group' => 'Bizonylatok'],
            ['id' => 137, 'name' => 'create-sales-invoice', 'label' => 'Kimenő számla létrehozása', 'group' => 'Bizonylatok'],
            ['id' => 138, 'name' => 'edit-sales-invoice', 'label' => 'Kimenő számla szerkesztése', 'group' => 'Bizonylatok'],

            ['id' => 144, 'name' => 'view-delivery-notes', 'label' => 'Szállítólevelek megtekintése', 'group' => 'Bizonylatok'],
            ['id' => 145, 'name' => 'create-delivery-note', 'label' => 'Szállítólevél létrehozása', 'group' => 'Bizonylatok'],
            ['id' => 146, 'name' => 'edit-delivery-note', 'label' => 'Szállítólevél szerkesztése', 'group' => 'Bizonylatok'],
            ['id' => 147, 'name' => 'delete-delivery-note', 'label' => 'Szállítólevél törlése', 'group' => 'Bizonylatok'],

            ['id' => 152, 'name' => 'view-goods-receipts', 'label' => 'Bevételezések megtekintése', 'group' => 'Bizonylatok'],
            ['id' => 153, 'name' => 'create-goods-receipt', 'label' => 'Bevételezés létrehozása', 'group' => 'Bizonylatok'],
            ['id' => 154, 'name' => 'edit-goods-receipt', 'label' => 'Bevételezés szerkesztése', 'group' => 'Bizonylatok'],
            ['id' => 155, 'name' => 'delete-goods-receipt', 'label' => 'Bevételezés törlése', 'group' => 'Bizonylatok'],

            ['id' => 148, 'name' => 'view-warehouses', 'label' => 'Raktárak megtekintése', 'group' => 'Raktározás'],
            ['id' => 149, 'name' => 'create-warehouse', 'label' => 'Raktár létrehozása', 'group' => 'Raktározás'],
            ['id' => 150, 'name' => 'edit-warehouse', 'label' => 'Raktár szerkesztése', 'group' => 'Raktározás'],
            ['id' => 151, 'name' => 'delete-warehouse', 'label' => 'Raktár törlése', 'group' => 'Raktározás'],

            ['id' => 156, 'name' => 'view-warehouse-transfers', 'label' => 'Raktárközi átvezetések megtekintése', 'group' => 'Raktározás'],
            ['id' => 157, 'name' => 'create-warehouse-transfer', 'label' => 'Raktárközi átvezetés létrehozása', 'group' => 'Raktározás'],
            ['id' => 158, 'name' => 'edit-warehouse-transfer', 'label' => 'Raktárközi átvezetés szerkesztése', 'group' => 'Raktározás'],
            ['id' => 159, 'name' => 'delete-warehouse-transfer', 'label' => 'Raktárközi átvezetés törlése', 'group' => 'Raktározás'],

            ['id' => 160, 'name' => 'view-stocktakes', 'label' => 'Leltárak megtekintése', 'group' => 'Raktározás'],
            ['id' => 161, 'name' => 'create-stocktake', 'label' => 'Leltár létrehozása', 'group' => 'Raktározás'],
            ['id' => 162, 'name' => 'edit-stocktake', 'label' => 'Leltár szerkesztése', 'group' => 'Raktározás'],
            ['id' => 163, 'name' => 'delete-stocktake', 'label' => 'Leltár törlése', 'group' => 'Raktározás'],
            ['id' => 179, 'name' => 'review-stocktake', 'label' => 'Leltár eltérések megtekintése és ellenőrzése', 'group' => 'Raktározás'],
            ['id' => 180, 'name' => 'close-stocktake', 'label' => 'Leltár lezárása (készlet módosítás)', 'group' => 'Raktározás'],

            ['id' => 164, 'name' => 'view-documents', 'label' => 'Dokumentumok megtekintése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 165, 'name' => 'create-documents', 'label' => 'Dokumentum létrehozása', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 166, 'name' => 'edit-documents', 'label' => 'Dokumentum szerkesztése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 167, 'name' => 'delete-documents', 'label' => 'Dokumentum törlése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 168, 'name' => 'view-contract-products', 'label' => 'Szerződések termék db', 'group' => 'Jelentések - Ügyviteli'],

            ['id' => 181, 'name' => 'reset-contract-deposit-transfer-flag', 'label' => 'Foglaló összeg átutalásra került jelölés visszaállítása', 'group' => 'Ügyviteli folyamatok'],

            ['id' => 182, 'name' => 'view-promotions', 'label' => 'Promóciók megtekintése', 'group' => 'Webshop'],
            ['id' => 183, 'name' => 'create-promotion', 'label' => 'Promóció létrehozása', 'group' => 'Webshop'],
            ['id' => 184, 'name' => 'edit-promotion', 'label' => 'Promóció szerkesztése', 'group' => 'Webshop'],
            ['id' => 185, 'name' => 'delete-promotion', 'label' => 'Promóció törlése', 'group' => 'Webshop'],

            ['id' => 186, 'name' => 'view-satisfaction-surveys', 'label' => 'Elégedettségi kérdőívek megtekintése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 187, 'name' => 'create-satisfaction-survey', 'label' => 'Elégedettségi kérdőív létrehozása', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 188, 'name' => 'edit-satisfaction-survey', 'label' => 'Elégedettségi kérdőív szerkesztése', 'group' => 'Ügyviteli folyamatok'],
            ['id' => 189, 'name' => 'delete-satisfaction-survey', 'label' => 'Elégedettségi kérdőív törlése', 'group' => 'Ügyviteli folyamatok'],
        ];

        foreach ($permissions as $perm) {
            Permission::updateOrCreate(
                ['id' => $perm['id']],
                array_merge($perm, [
                    'guard_name' => 'admin',
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ])
            );
        }
    }
}
