# Siteye özel klasörler

Her site `STORE_CODE` değeriyle eşleşen bir klasör açabilir (örn. `sites/tesbih/`).
Çekirdek koda dokunmadan siteye özel davranış buradan eklenir. `php artisan store:install` bu iskeleti oluşturur.
Klasör çekirdek depoyla birlikte sürümlenir; her site yalnızca kendi `STORE_CODE` klasörünü yükler (docs/DEPLOY.md).

```
sites/tesbih/
  bootstrap.php     # siteye özel kod — $app ve $store değişkenleri hazırdır
  lang/tr.json      # çeviri ezmeleri: {"Sepete ekle": "Sepete at"}
  views/            # tema görünüm ezmeleri (theme:: ad alanında önce burası aranır)
```

`bootstrap.php` örneği:

```php
<?php

use App\Domain\Order\Events\OrderPlaced;
use Illuminate\Support\Facades\Event;

Event::listen(OrderPlaced::class, fn ($e) => /* siteye özel entegrasyon */ null);
```
