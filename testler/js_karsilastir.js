// js/app.js içindeki NotHesap fonksiyonlarını PHP'nin ürettiği beklenen sonuçlarla karşılaştırır.
// Doğrudan değil, testler/calistir.php tarafından çalıştırılır:  node js_karsilastir.js <app.js> <vakalar.json>
'use strict';
const fs = require('fs');
const vm = require('vm');

const [, , appYolu, jsonYolu] = process.argv;
const veri = JSON.parse(fs.readFileSync(jsonYolu, 'utf8'));

// app.js sayfa olaylarını document'a bağlar; burada sahte bir document yeterli
const ortam = { document: { addEventListener() {} }, window: {} };
vm.runInNewContext(fs.readFileSync(appYolu, 'utf8'), ortam);
const H = ortam.NotHesap;

let gecen = 0;
let kalan = 0;
const ayni = (a, b) => JSON.stringify(a) === JSON.stringify(b);

for (const v of veri.vakalar) {
    const basari = H.basari(v.oran, v.vize, v.odev, v.final);
    const harf = basari === null ? null : H.harfBul(veri.harfler, basari).harf;
    const gereken = H.gerekenFinaller(veri.harfler, v.oran, v.vize, v.odev);
    const etiket = `oran ${JSON.stringify(v.oran)} vize ${v.vize} ödev ${v.odev} final ${v.final}`;
    for (const [ad, js, php] of [['başarı', basari, v.basari], ['harf', harf, v.harf], ['gereken', gereken, v.gereken]]) {
        if (ayni(js, php) || (typeof js === 'number' && typeof php === 'number' && Math.abs(js - php) < 1e-9)) {
            gecen++;
        } else if (kalan++ < 10) {
            console.log(`HATA  ${ad} farklı (${etiket}): JS ${JSON.stringify(js)} / PHP ${JSON.stringify(php)}`);
        }
    }
}
console.log(`${gecen} ${kalan}`);
process.exit(kalan ? 1 : 0);
