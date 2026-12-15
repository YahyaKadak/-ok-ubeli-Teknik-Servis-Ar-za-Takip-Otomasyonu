<?php
require_once 'baglanti.php';
require_once 'kur_api.php';

// Ekibinizin personel giriş sayfasıyla tam uyum için:
// Eğer henüz personel girişi yapılmadıysa test edebilmen için varsayılan 1. Şube personeli gibi açar,
// ekip arkadaşın giriş modülünü bağladığında $_SESSION['sube_id'] değerini otomatik kullanır.
$sube_id = $_SESSION['sube_id'] ?? 1;
$personel_adi = $_SESSION['ad_soyad'] ?? 'Şube Personeli';

$kurlar = getGuncelKurlar();

// 1. Durumlara göre aktif araç sayıları (5: Teslim Edildi hariç)
$sorgu = $db->prepare("
    SELECT durum_kodu, COUNT(*) as sayi 
    FROM ServisKayitlari 
    WHERE sube_id = ? AND durum_kodu IN (1, 2, 3, 4)
    GROUP BY durum_kodu
");
$sorgu->execute([$sube_id]);
$sonuclar = $sorgu->fetchAll();

$dagilim = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
$servisteki_toplam = 0;

foreach ($sonuclar as $satir) {
    $dagilim[(int)$satir['durum_kodu']] = (int)$satir['sayi'];
    $servisteki_toplam += (int)$satir['sayi'];
}

// 2. Bugün teslim edilecek araç sayısı
$bugun_sorgu = $db->prepare("
    SELECT COUNT(*) as sayi 
    FROM ServisKayitlari 
    WHERE sube_id = ? AND durum_kodu != 5 AND DATE(tahmini_teslim_tarihi) = CURDATE()
");
$bugun_sorgu->execute([$sube_id]);
$bugun_teslim = (int)$bugun_sorgu->fetch()['sayi'];

// 3. Teslimatı yaklaşan araçların hızlı listesi
$liste_sorgu = $db->prepare("
    SELECT s.id, a.plaka, a.marka_model, s.durum_kodu, s.tahmini_teslim_tarihi, k.ad_soyad 
    FROM ServisKayitlari s
    JOIN Araclar a ON s.arac_id = a.id
    JOIN Kullanicilar k ON a.musteri_id = k.id
    WHERE s.sube_id = ? AND s.durum_kodu IN (1, 2, 3, 4)
    ORDER BY s.tahmini_teslim_tarihi ASC LIMIT 6
");
$liste_sorgu->execute([$sube_id]);
$yaklasan_araclar = $liste_sorgu->fetchAll();

$durum_isimleri = [
    1 => 'Servise Alındı',
    2 => 'Parça Bekliyor',
    3 => 'Tamirde',
    4 => 'Araç Hazır'
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Personel İstatistik Dashboard</title>
    <!-- Grafik kütüphanesi (Chart.js) -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Ekibin 4 Farklı Temasıyla Tam Uyumlu CSS Değişkenleri */
        :root {
            --primary-color: #2563eb;
            --bg-color: #f3f4f6;
            --card-bg: #ffffff;
            --text-color: #1f2937;
        }

        body {
            background-color: var(--bg-color);
            color: var(--text-color);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 24px;
        }
        .container { max-width: 1150px; margin: 0 auto; }
        .header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 24px;
        }
        /* Üst 4 Özet Bilgi Kartı */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 18px;
            margin-bottom: 24px;
        }
        .kpi-card {
            background-color: var(--card-bg);
            padding: 20px;
            border-radius: 12px;
            border-top: 4px solid var(--primary-color);
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
        }
        .kpi-title { font-size: 13px; opacity: 0.75; margin-bottom: 8px; font-weight: 600; }
        .kpi-value { font-size: 26px; font-weight: bold; color: var(--primary-color); }

        /* Alt Grafik ve Liste Düzeni */
        .bottom-grid {
            display: grid;
            grid-template-columns: 1fr 1.5fr;
            gap: 20px;
        }
        @media (max-width: 800px) { .bottom-grid { grid-template-columns: 1fr; } }

        .card {
            background-color: var(--card-bg);
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
            border: 1px solid rgba(128,128,128,0.15);
        }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { padding: 12px 10px; text-align: left; border-bottom: 1px solid rgba(128,128,128,0.15); font-size: 14px; }
        .badge {
            background-color: var(--primary-color);
            color: #fff;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
        }
    </style>
</head>
<body>

<div class="container">
    <div class="header">
        <div>
            <h2 style="margin: 0; color: var(--primary-color);">Personel Kontrol Paneli (Şube #<?= $sube_id ?>)</h2>
            <small style="opacity: 0.8;">Hoş geldiniz, <strong><?= htmlspecialchars($personel_adi) ?></strong></small>
        </div>
        <a href="musteri_portal.php" target="_blank" style="padding: 8px 14px; background: var(--primary-color); color: #fff; text-decoration: none; border-radius: 6px; font-size: 13px;">
            Müşteri Portalını Aç ↗
        </a>
    </div>

    <!-- ÜST KISIM: 4 ÖZET BİLGİ KARTI -->
    <div class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-title">SERVİSTEKİ TOPLAM ARAÇ</div>
            <div class="kpi-value"><?= $servisteki_toplam ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-title">PARÇA BEKLEYEN ARAÇLAR</div>
            <div class="kpi-value"><?= $dagilim[2] ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-title">BUGÜN TESLİM EDİLECEKLER</div>
            <div class="kpi-value"><?= $bugun_teslim ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-title">GÜNCEL DÖVİZ KURU (<?= $kurlar['kaynak'] ?>)</div>
            <div class="kpi-value" style="font-size: 18px; padding-top: 6px;">
                1$ = <?= $kurlar['USD'] ?>₺ | 1€ = <?= $kurlar['EUR'] ?>₺
            </div>
        </div>
    </div>

    <!-- ALT KISIM: GRAFİK VE YAKLAŞAN TESLİMATLAR -->
    <div class="bottom-grid">
        <!-- Sol: Durum Dağılım Grafiği -->
        <div class="card">
            <h4 style="margin-top: 0;">Araç Durum Dağılımı</h4>
            <div style="height: 250px; position: relative;">
                <canvas id="durumGrafigi"></canvas>
            </div>
        </div>

        <!-- Sağ: Teslimatı Yaklaşan Araçlar -->
        <div class="card">
            <h4 style="margin-top: 0;">Teslimatı Yaklaşan Araçlar</h4>
            <table>
                <thead>
                    <tr>
                        <th>Plaka</th>
                        <th>Araç / Müşteri</th>
                        <th>Durum</th>
                        <th>Hedef Tarih</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($yaklasan_araclar)): ?>
                        <tr><td colspan="4">Aktif servis kaydı bulunmuyor.</td></tr>
                    <?php else: ?>
                        <?php foreach ($yaklasan_araclar as $arac): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($arac['plaka']) ?></strong></td>
                            <td>
                                <?= htmlspecialchars($arac['marka_model']) ?><br>
                                <small style="opacity: 0.75;"><?= htmlspecialchars($arac['ad_soyad']) ?></small>
                            </td>
                            <td><span class="badge"><?= $durum_isimleri[$arac['durum_kodu']] ?></span></td>
                            <td><?= date('d.m.Y', strtotime($arac['tahmini_teslim_tarihi'])) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    // Tema değişkenlerinden renkleri otomatik okuyarak grafiği çizer
    const primaryColor = getComputedStyle(document.documentElement).getPropertyValue('--primary-color').trim() || '#2563eb';
    const textColor = getComputedStyle(document.documentElement).getPropertyValue('--text-color').trim() || '#1f2937';

    const ctx = document.getElementById('durumGrafigi').getContext('2d');
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: ['Servise Alındı', 'Parça Bekliyor', 'Tamirde', 'Araç Hazır'],
            datasets: [{
                data: [<?= $dagilim[1] ?>, <?= $dagilim[2] ?>, <?= $dagilim[3] ?>, <?= $dagilim[4] ?>],
                backgroundColor: [primaryColor, '#f59e0b', '#6366f1', '#10b981'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { color: textColor }
                }
            }
        }
    });
</script>

</body>
</html>