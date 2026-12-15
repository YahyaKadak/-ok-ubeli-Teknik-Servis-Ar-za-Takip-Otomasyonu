<?php
function getGuncelKurlar() {
    $tcmb_url = "https://www.tcmb.gov.tr/kurlar/today.xml";
    $ctx = stream_context_create(['http' => ['timeout' => 3]]);
    $xml_icerik = @file_get_contents($tcmb_url, false, $ctx);

    if ($xml_icerik !== false) {
        $xml = @simplexml_load_string($xml_icerik);
        if ($xml !== false) {
            $usd = 1; $eur = 1;
            foreach ($xml->Currency as $currency) {
                $kod = (string)$currency['CurrencyCode'];
                if ($kod === 'USD') $usd = (float)$currency->BanknoteSelling;
                elseif ($kod === 'EUR') $eur = (float)$currency->BanknoteSelling;
            }
            if ($usd > 1 && $eur > 1) {
                return ['TL' => 1.00, 'USD' => round($usd, 2), 'EUR' => round($eur, 2), 'kaynak' => 'TCMB Canlı API'];
            }
        }
    }
    return ['TL' => 1.00, 'USD' => 34.50, 'EUR' => 37.20, 'kaynak' => 'Sistem Yedek Kuru'];
}
?>