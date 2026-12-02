/*
 * Mağaza önyüzü betiği (Faz 15): yalnızca Alpine.
 * Mağazada Livewire bileşeni yok; Livewire paketi (≈84 KB gzip) yerine Alpine (≈15 KB gzip) yüklenir.
 * Yönetim paneli (Filament) kendi Livewire/Alpine paketini kullanmaya devam eder.
 */
import Alpine from 'alpinejs';
import productGallery from './product-gallery';

window.Alpine = Alpine;
Alpine.data('productGallery', productGallery);
Alpine.start();
