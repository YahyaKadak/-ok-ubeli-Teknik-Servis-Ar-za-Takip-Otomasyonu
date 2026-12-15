<?php
require_once 'baglanti.php';
require_once 'kur_api.php';

$hata_mesaji = "";
$bildirim_mesaji = "";

// 1. ÇIKIŞ YAPMA İŞLEMİ
if (isset($_GET['cikis'])) {
    unset($_SESSION['musteri_arac_id']);
    header("Location: musteri_portal.php");
    exit;
}

// 2. TAKİP KODU HATIRLATMA (SMS / MAIL SİMÜLASYONU)
if (isset($_POST['kod_gonder'])) {
    $plaka_sor = strtoupper(str_replace(' ', '', trim($_POST['hatirlat_plaka'])));
    $sorgu = $db->prepare("SELECT a.takip_kodu, k.telefon, k.email FROM Araclar a JOIN Kullanicilar k ON a.musteri_id = k.id WHERE a.plaka = ?");
    $sorgu->execute([$plaka_sor]);
    $kayit = $sorgu->fetch();

    if ($kayit) {
        $bildirim_mesaji = "Takip kodunuz sistemde kayıtlı " . htmlspecialchars($kayit['telefon']) . " numaralı telefona SMS olarak gönderildi! (Test Kodu: " . $kayit['takip_kodu'] . ")";
    } else {
        $hata_mesaji = "Bu plakaya ait aktif bir kayıt bulunamadı.";
    }
}

// 3. MÜŞTERİ GİRİŞ KONTROLÜ (PLAKA + TAKİP KODU)
if (isset($_POST['giris_yap'])) {
    $plaka = strtoupper(str_replace(' ', '', trim($_POST['plaka'])));
    $takip_kodu = trim($_POST['takip_kodu']);

    $sorgu = $db->prepare("SELECT id FROM Araclar WHERE plaka = ? AND takip_kodu = ?");
    $sorgu->execute([$plaka, $takip_kodu]);
    $arac = $sorgu->fetch();

    if ($arac) {
        // Güvenlik: Sadece kendi aracının ID'sini oturuma kaydet
        $_SESSION['musteri_arac_id'] = $arac['id'];
    } else {
        $hata_mesaji = "Plaka veya takip kodu hatalı! Lütfen kontrol edin.";
    }
}

// 4. EĞER MÜŞTERİ GİRİŞ YAPMIŞSA SADECE KENDİ ARACININ VERİLERİNİ ÇEK
$servis_detay = null;
$parcalar = [];
$kurlar = getGuncelKurlar();

if (isset($_SESSION['musteri_arac_id'])) {
    $arac_id = $_SESSION['musteri_arac_id'];

    $sorgu = $db->prepare("
        SELECT s.*, a.plaka, a.marka_model, a.yil, k.ad_soyad 
        FROM ServisKayitlari s
        JOIN Araclar a ON s.arac_id = a.id
        JOIN Kullanicilar k ON a.musteri_id = k.id
        WHERE s.arac_id = ?
        ORDER BY s.giris_tarihi DESC LIMIT 1
    ");
    $sorgu->execute([$arac_id]);
    $servis_detay = $sorgu->fetch();

    if ($servis_detay) {
        $parca_sorgu = $db->prepare("SELECT * FROM ServisParcalari WHERE servis_id = ?");
        $parca_sorgu->execute([$servis_detay['id']]);
        $parcalar = $parca_sorgu->fetchAll();
    }
}

// Tahmini Teslim Süresi Hesaplama Fonksiyonu
function teslimSuresiMetni($durum, $hedef_tarih) {
    if ($durum == 4) return "Aracınız Teslimata Hazır! Şubemizden teslim alabilirsiniz.";
    if ($durum == 5) return "Aracınız teslim edilmiştir.";

    $bugun = new DateTime(date('Y-m-d'));
    $hedef = new DateTime($hedef_tarih);
    $fark = (int)$bugun->diff($hedef)->format("%r%a");

    if ($durum == 2) {
        return "Parça tedariği bekleniyor. Tahmini " . ($fark > 0 ? "$fark gün içinde" : "en kısa sürede") . " hazır olacak.";
    }
    if ($fark < 0) return "Son kontroller yapılıyor (Bugün içinde hazır).";
    if ($fark == 0) return "Bugün teslimata hazır olacak.";
    return "Tahmini $fark gün içinde hazır.";
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Araç Sahibi Takip Portalı</title>
    <style>
        /* Ekibin 4 Farklı Teması İçin Varsayılan Değişkenler (Ortak tema CSS'i bağlandığında otomatik ezilir) */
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
            padding: 20px;
        }
        .container { max-width: 900px; margin: 0 auto; }
        .card {
            background-color: var(--card-bg);
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            margin-bottom: 20px;
            border: 1px solid rgba(128,128,128,0.15);
        }
        .btn {
            background-color: var(--primary-color);
            color: #fff;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-weight: bold;
            width: 100%;
            font-size: 15px;
        }
        .btn:hover { opacity: 0.9; }
        input[type="text"], input[type="password"] {
            width: 100%;
            padding: 12px;
            margin: 8px 0 16px 0;
            border: 1px solid rgba(128,128,128,0.3);
            border-radius: 8px;
            background-color: var(--bg-color);
            color: var(--text-color);
            box-sizing: border-box;
        }
        /* Stepper (İlerleme Çubuğu) */
        .stepper { display: flex; justify-content: space-between; margin: 30px 0; position: relative; }
        .step { flex: 1; text-align: center; position: relative; }
        .step::before {
            content: ""; position: absolute; top: 18px; left: -50%; width: 100%; height: 4px;
            background-color: rgba(128,128,128,0.25); z-index: 1;
        }
        .step:first-child::before { content: none; }
        .step-circle {
            width: 38px; height: 38px; border-radius: 50%; background-color: var(--bg-color);
            border: 3px solid rgba(128,128,128,0.3); display: inline-flex; align-items: center;
            justify-content: center; font-weight: bold; position: relative; z-index: 2; margin-bottom: 8px;
        }
        .step.active .step-circle, .step.done .step-circle {
            background-color: var(--primary-color); border-color: var(--primary-color); color: #fff;
        }
        .step.done::before { background-color: var(--primary-color); }
        
        /* Vurgu Kartı */
        .highlight-box {
            border-left: 6px solid var(--primary-color);
            background-color: var(--card-bg);
            padding: 18px;
            border-radius: 8px;
        }
        /* Tablo */
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { padding: 12px; text-align: left; border-bottom: 1px solid rgba(128,128,128,0.2); }
        .alert-err { color: #dc2626; font-weight: 600; margin-bottom: 10px; }
        .alert-ok { color: #16a34a; font-weight: 600; margin-bottom: 10px; }
    </style>
</head>
<body>

<div class="container">
    <?php if (!isset($_SESSION['musteri_arac_id'])): ?>
        <!-- GİRİŞ EKRANI -->
        <div class="card" style="max-width: 440px; margin: 40px auto;">
            <h2 style="text-align: center; color: var(--primary-color); margin-top: 0;">Araç Servis Takip Portalı</h2>
            <p style="text-align: center; font-size: 14px; opacity: 0.8;">Aracınızın durumunu görmek için plaka ve takip kodunu giriniz.</p>

            <?php if ($hata_mesaji): ?><div class="alert-err"><?= $hata_mesaji ?></div><?php endif; ?>
            <?php if ($bildirim_mesaji): ?><div class="alert-ok"><?= $bildirim_mesaji ?></div><?php endif; ?>

            <form method="POST">
                <label>Araç Plakası</label>
                <input type="text" name="plaka" placeholder="Örn: 34ABC123" required>

                <label>Takip Kodu</label>
                <input type="password" name="takip_kodu" placeholder="Örn: 987654" required>

                <button type="submit" name="giris_yap" class="btn">Aracımı Sorgula</button>
            </form>

            <hr style="margin: 25px 0; border: 0; border-top: 1px solid rgba(128,128,128,0.2);">

            <!-- SMS / Mail Bildirim Test Alanı -->
            <form method="POST">
                <p style="font-size: 13px; margin-bottom: 5px; opacity: 0.8;">Takip kodunuzu unuttunuz mu?</p>
                <div style="display: flex; gap: 8px;">
                    <input type="text" name="hatirlat_plaka" placeholder="Plakanızı yazın" required style="margin: 0;">
                    <button type="submit" name="kod_gonder" class="btn" style="width: auto; white-space: nowrap;">SMS/Mail Gönder</button>
                </div>
            </form>
        </div>

    <?php else: ?>
        <!-- MÜŞTERİ ARAÇ TAKİP EKRANI (READ-ONLY) -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
            <div>
                <h2 style="margin: 0; color: var(--primary-color);"><?= htmlspecialchars($servis_detay['plaka']) ?> - <?= htmlspecialchars($servis_detay['marka_model']) ?></h2>
                <small>Sayın <strong><?= htmlspecialchars($servis_detay['ad_soyad']) ?></strong> | Şikayet: <?= htmlspecialchars($servis_detay['ariza_aciklamasi']) ?></small>
            </div>
            <a href="?cikis=1" style="padding: 8px 16px; border: 1px solid var(--text-color); border-radius: 6px; text-decoration: none; color: var(--text-color); font-size: 14px;">Güvenli Çıkış</a>
        </div>

        <!-- Dinamik Tahmini Teslim Kartı -->
        <div class="card highlight-box">
            <small style="text-transform: uppercase; opacity: 0.7;">Tahmini Teslim Süresi</small>
            <h3 style="margin: 6px 0 0 0; color: var(--primary-color);">
                <?= teslimSuresiMetni($servis_detay['durum_kodu'], $servis_detay['tahmini_teslim_tarihi']) ?>
            </h3>
        </div>

        <!-- 4 Aşamalı İlerleme Çubuğu -->
        <div class="card">
            <h4 style="margin-top: 0;">Güncel Servis Aşaması</h4>
            <?php $d = (int)$servis_detay['durum_kodu']; ?>
            <div class="stepper">
                <div class="step <?= $d > 1 ? 'done' : ($d == 1 ? 'active' : '') ?>">
                    <div class="step-circle">1</div>
                    <div>Servise Alındı</div>
                </div>
                <div class="step <?= $d > 2 ? 'done' : ($d == 2 ? 'active' : '') ?>">
                    <div class="step-circle">2</div>
                    <div>Parça Bekliyor</div>
                </div>
                <div class="step <?= $d > 3 ? 'done' : ($d == 3 ? 'active' : '') ?>">
                    <div class="step-circle">3</div>
                    <div>Tamirde</div>
                </div>
                <div class="step <?= $d >= 4 ? 'active' : '' ?>">
                    <div class="step-circle">4</div>
                    <div>Araç Hazır</div>
                </div>
            </div>
        </div>

        <!-- Salt Okunur Maliyet ve Yedek Parça Özeti -->
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <h4 style="margin: 0;">Yedek Parça ve Maliyet Özeti (Salt Okunur)</h4>
                <small style="opacity: 0.8;">Kur (<?= $kurlar['kaynak'] ?>): 1$ = <?= $kurlar['USD'] ?>₺ | 1€ = <?= $kurlar['EUR'] ?>₺</small>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Parça Açıklaması</th>
                        <th>Adet</th>
                        <th>Döviz Birim Fiyat</th>
                        <th>TL Karşılığı</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $toplam_parca_tl = 0;
                    foreach ($parcalar as $p): 
                        $kur = $kurlar[$p['para_birimi']] ?? 1;
                        $satir_tl = $p['adet'] * $p['birim_fiyat_doviz'] * $kur;
                        $toplam_parca_tl += $satir_tl;
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($p['parca_adi']) ?></td>
                        <td><?= $p['adet'] ?></td>
                        <td><?= number_format($p['birim_fiyat_doviz'], 2) ?> <?= $p['para_birimi'] ?></td>
                        <td><?= number_format($satir_tl, 2) ?> ₺</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3" style="text-align: right;">İşçilik Ücreti:</td>
                        <td><?= number_format($servis_detay['iscilik_ucreti_tl'], 2) ?> ₺</td>
                    </tr>
                    <tr style="font-size: 18px; font-weight: bold; color: var(--primary-color);">
                        <td colspan="3" style="text-align: right;">Toplam Maliyet:</td>
                        <td><?= number_format($toplam_parca_tl + $servis_detay['iscilik_ucreti_tl'], 2) ?> ₺</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>
</div>

</body>
</html>