// Akademik Takip - istemci tarafı etkileşimler

// Not hesabı: hesaplama.php ile aynı kurallar (testler/ klasöründeki testler ikisini karşılaştırır).
// A: oranlar 0-1 aralığında {vize, odev, final}; oranı 0 olan not gerekmez.
var NotHesap = {
    // Başarı notu önce tam sayıya yuvarlanır (,5 ve üstü yukarı): hesaplama.php'deki yuvarlanmisPuan ile aynı
    harfBul: function (harfler, puan) {
        puan = Math.floor(puan + 0.5 + 1e-9);
        for (var i = 0; i < harfler.length; i++) {
            if (puan >= harfler[i][0]) {
                return { harf: harfler[i][1], katsayi: harfler[i][2] };
            }
        }
        return { harf: 'FF', katsayi: 0 };
    },

    basari: function (A, vize, odev, sinav) {
        if ((vize === null && A.vize > 0) || (odev === null && A.odev > 0) || sinav === null) return null;
        return Math.round(((vize || 0) * A.vize + (odev || 0) * A.odev + sinav * A.final) * 100) / 100;
    },

    // Her harf için [harf, gereken final] listesi; mümkün değilse gereken null. Vize/ödev eksikse null döner.
    gerekenFinaller: function (harfler, A, vize, odev) {
        if ((vize === null && A.vize > 0) || (odev === null && A.odev > 0)) return null;
        var mevcut = (vize || 0) * A.vize + (odev || 0) * A.odev;
        var liste = [];
        harfler.forEach(function (s) {
            if (s[0] < 55) return; // DD ve altı hedef olarak gösterilmez
            var gereken = Math.ceil((s[0] - 0.5 - mevcut) / A.final - 1e-9); // eşiğin 0,5 altı, yuvarlanınca yeter
            // Başarı notu önce iki haneye yuvarlandığından sonuç bir puan kayabilir; basari ile kontrol edilir
            var yeter = function (f) {
                return Math.floor(NotHesap.basari(A, vize, odev, f) + 0.5 + 1e-9) >= s[0];
            };
            while (gereken > 0 && gereken <= 101 && yeter(gereken - 1)) gereken--;
            while (gereken >= 0 && gereken <= 100 && !yeter(gereken)) gereken++;
            liste.push([s[1], gereken > 100 ? null : Math.max(0, gereken)]);
        });
        return liste;
    }
};

document.addEventListener('DOMContentLoaded', function () {

    // Mobil menü
    var menuDugme = document.querySelector('[data-menu-dugme]');
    var menu = document.querySelector('[data-menu]');
    if (menuDugme && menu) {
        menuDugme.addEventListener('click', function () {
            menu.classList.toggle('acik');
        });
    }

    // Açık / koyu tema düğmesi
    var kok = document.documentElement;
    function temaDugmeleriniGuncelle() {
        var koyu = kok.getAttribute('data-tema') === 'koyu';
        document.querySelectorAll('[data-tema-dugme]').forEach(function (d) {
            d.textContent = koyu ? '☀' : '☾';
            d.title = koyu ? 'Açık temaya geç' : 'Koyu temaya geç';
        });
    }
    document.querySelectorAll('[data-tema-dugme]').forEach(function (d) {
        d.addEventListener('click', function () {
            var yeni = kok.getAttribute('data-tema') === 'koyu' ? 'acik' : 'koyu';
            kok.setAttribute('data-tema', yeni);
            localStorage.setItem('tema', yeni);
            temaDugmeleriniGuncelle();
        });
    });
    temaDugmeleriniGuncelle();

    // Silme gibi işlemler öncesi onay
    document.querySelectorAll('form[data-onay]').forEach(function (form) {
        form.addEventListener('submit', function (olay) {
            if (!confirm(form.getAttribute('data-onay'))) {
                olay.preventDefault();
            }
        });
    });

    // Seçim değişince formu gönder (dönem seçimi)
    document.querySelectorAll('[data-otomatik-gonder]').forEach(function (secim) {
        secim.addEventListener('change', function () {
            secim.form.submit();
        });
    });

    // Kayıt formunda şifre tekrarı kontrolü
    document.querySelectorAll('[data-esles]').forEach(function (girdi) {
        var hedef = girdi.form.querySelector('[name="' + girdi.getAttribute('data-esles') + '"]');
        function kontrol() {
            girdi.setCustomValidity(girdi.value === hedef.value ? '' : 'Şifreler eşleşmiyor.');
        }
        girdi.addEventListener('input', kontrol);
        hedef.addEventListener('input', kontrol);
    });

    // Tamamlanan ödevleri gizle (tercih tarayıcıda saklanır)
    var gizle = document.querySelector('[data-tamamlananlari-gizle]');
    if (gizle) {
        function uygula() {
            document.querySelectorAll('[data-gorev].tamam').forEach(function (li) {
                li.hidden = gizle.checked;
            });
            localStorage.setItem('tamamlananlariGizle', gizle.checked ? '1' : '0');
        }
        gizle.checked = localStorage.getItem('tamamlananlariGizle') === '1';
        gizle.addEventListener('change', uygula);
        uygula();
    }

    // 48 saatten az kalan sınavlar için saat cinsinden geri sayım
    var geriSayimlar = document.querySelectorAll('[data-geri-sayim]');
    function geriSayimGuncelle() {
        geriSayimlar.forEach(function (el) {
            var hedef = new Date(el.getAttribute('data-geri-sayim').replace(' ', 'T'));
            var saat = (hedef - new Date()) / 3600000;
            if (saat > 0 && saat < 48) {
                el.textContent = Math.floor(saat) + ' saat ' + Math.floor((saat % 1) * 60) + ' dk';
            }
        });
    }
    if (geriSayimlar.length) {
        geriSayimGuncelle();
        setInterval(geriSayimGuncelle, 60000);
    }

    notHesaplayici();
    oranFormu();
    grafikIpucu();
});

// Not oranı formu: hazır seçenek kutuları doldurur, toplam 100 değilse uyarır
function oranFormu() {
    var form = document.querySelector('[data-oran-formu]');
    if (!form) {
        return;
    }
    var secim = form.querySelector('[data-hazir-oran]');
    var girdiler = ['vize', 'odev', 'final'].map(function (a) {
        return form.querySelector('[name="agirlik_' + a + '"]');
    });
    var toplamYazi = form.querySelector('[data-oran-toplam]');

    function toplamGoster() {
        var toplam = girdiler.reduce(function (t, g) { return t + (parseFloat(g.value) || 0); }, 0);
        toplam = Math.round(toplam * 100) / 100;
        toplamYazi.textContent = 'Toplam: %' + String(toplam).replace('.', ',') + (toplam === 100 ? ' ✓' : ' (100 olmalı)');
        toplamYazi.classList.toggle('hata-metni', toplam !== 100);
        girdiler[2].setCustomValidity(toplam === 100 ? '' : 'Oranların toplamı 100 olmalı.');
    }

    secim.addEventListener('change', function () {
        if (secim.value) {
            secim.value.split(',').forEach(function (v, i) { girdiler[i].value = v; });
            toplamGoster();
        }
    });
    girdiler.forEach(function (g) {
        g.addEventListener('input', function () {
            secim.value = '';
            toplamGoster();
        });
    });
    toplamGoster();
    form.scrollIntoView({ block: 'center' });
}

// Performans grafiği: dönemin üzerine gelince dikey çizgi ve değerleri gösterir
function grafikIpucu() {
    var grafik = document.querySelector('[data-grafik]');
    if (!grafik) {
        return;
    }
    var svg = grafik.querySelector('svg');
    var alan = grafik.querySelector('.grafik-alan');
    var cizgi = grafik.querySelector('[data-artiimleci]');
    var ipucu = grafik.querySelector('[data-grafik-ipucu]');
    var genislik = svg.viewBox.baseVal.width;

    function goster(rect) {
        var x = parseFloat(rect.getAttribute('data-x'));
        cizgi.setAttribute('x1', x);
        cizgi.setAttribute('x2', x);
        cizgi.removeAttribute('hidden');

        ipucu.innerHTML = '';
        var baslik = document.createElement('strong');
        baslik.textContent = rect.getAttribute('data-donem');
        ipucu.appendChild(baslik);
        [['seri-ano', 'ANO', 'data-ano'], ['seri-agno kesikli', 'AGNO', 'data-agno']].forEach(function (s) {
            var satir = document.createElement('div');
            satir.className = 'ipucu-satir';
            satir.innerHTML = '<i class="cizgi-ornek ' + s[0] + '"></i>';
            satir.appendChild(document.createTextNode(s[1] + ': ' + rect.getAttribute(s[2])));
            ipucu.appendChild(satir);
        });
        ipucu.hidden = false;

        // İpucunu noktanın yanına yerleştir, kenardan taşarsa diğer tarafa al
        var oran = alan.clientWidth / genislik;
        var px = x * oran;
        var sol = px + 12;
        if (sol + ipucu.offsetWidth > alan.clientWidth) {
            sol = px - ipucu.offsetWidth - 12;
        }
        ipucu.style.left = Math.max(0, sol) + 'px';
    }

    function gizle() {
        cizgi.setAttribute('hidden', '');
        ipucu.hidden = true;
    }

    grafik.querySelectorAll('.isabet').forEach(function (rect) {
        rect.addEventListener('mouseenter', function () { goster(rect); });
        rect.addEventListener('click', function () { goster(rect); }); // dokunmatik ekranlar için
    });
    svg.addEventListener('mouseleave', gizle);
}

// Notlar sayfası: başarı notu, harf notu, finalden gereken not ve tahmini ortalamaları canlı hesaplar
function notHesaplayici() {
    var K = window.NOT_KURALLARI;
    var satirlar = document.querySelectorAll('[data-not-satiri]');
    if (!K || !satirlar.length) {
        return;
    }

    function sayi(girdi) {
        var v = girdi.value.trim().replace(',', '.');
        if (v === '') return null;
        v = parseFloat(v);
        return (isNaN(v) || v < 0 || v > 100) ? null : v;
    }

    function harfBul(puan) {
        return NotHesap.harfBul(K.harfler, puan);
    }

    var basari = NotHesap.basari;

    function oranlar(satir) {
        return {
            vize: parseFloat(satir.getAttribute('data-agirlik-vize')) / 100,
            odev: parseFloat(satir.getAttribute('data-agirlik-odev')) / 100,
            final: parseFloat(satir.getAttribute('data-agirlik-final')) / 100
        };
    }

    function ortalama(toplamAgirlik, toplamAkts) {
        return toplamAkts ? (Math.round(toplamAgirlik / toplamAkts * 100) / 100) : null;
    }

    function yaz(deger) {
        return deger === null ? '–' : deger.toFixed(2).replace('.', ',');
    }

    function harfEtiketi(harf, tahmini) {
        return '<span class="harf harf-' + harf + (tahmini ? ' tahmini' : '') + '">' + harf + '</span>';
    }

    // Tahmini AGNO: her dersin son notu sayılır (tekrar alınan derste son alınan not geçerlidir).
    // Bu dönemin dersi notluysa ve ders daha sonraki bir dönemde alınmamışsa bu dönemin notu,
    // değilse diğer dönemdeki son not kullanılır.
    function tahminiAgno(buDonem) {
        var dersler = {};
        Object.keys(K.digerDersler).forEach(function (id) { dersler[id] = K.digerDersler[id]; });
        Object.keys(buDonem).forEach(function (id) {
            if (!dersler[id] || dersler[id].anahtar < K.donemAnahtari) {
                dersler[id] = buDonem[id];
            }
        });
        var toplamCarpan = 0, toplamAgirlik = 0;
        Object.keys(dersler).forEach(function (id) {
            toplamCarpan += dersler[id].carpan;
            toplamAgirlik += dersler[id].carpan * dersler[id].katsayi;
        });
        return ortalama(toplamAgirlik, toplamCarpan);
    }

    function hesapla() {
        var gercekAkts = 0, gercekAgirlik = 0, tahminAkts = 0, tahminAgirlik = 0;
        var tumuKesin = true;
        var sonuclar = [];
        var buDonem = {}; // ders id -> bu dönemde notu (kesin ya da beklenen) olan dersin çarpanı ve katsayısı

        satirlar.forEach(function (satir) {
            // Transkriptten gelen kesin not: girdisi yok, harf ve katsayı sabit
            var tHarf = satir.getAttribute('data-transkript-harf');
            if (tHarf) {
                var tAkts = parseFloat(satir.getAttribute('data-carpan')); // kredi ya da AKTS
                var tKatsayi = parseFloat(satir.getAttribute('data-transkript-katsayi'));
                gercekAkts += tAkts;
                gercekAgirlik += tAkts * tKatsayi;
                tahminAkts += tAkts;
                tahminAgirlik += tAkts * tKatsayi;
                buDonem[satir.getAttribute('data-ders-id')] = { carpan: tAkts, katsayi: tKatsayi };
                sonuclar.push({ satir: satir, harf: tHarf, tahmini: false });
                return;
            }
            var g = {};
            satir.querySelectorAll('[data-alan]').forEach(function (girdi) {
                g[girdi.getAttribute('data-alan')] = sayi(girdi);
            });
            var akts = parseFloat(satir.getAttribute('data-carpan')); // kredi ya da AKTS
            var A = oranlar(satir);
            var sinav = g.butunleme !== null ? g.butunleme : g.final;
            var kesin = basari(A, g.vize, g.odev, sinav);
            var tahmini = kesin === null ? basari(A, g.vize, g.odev, g.beklenen) : null;
            var puan = kesin !== null ? kesin : tahmini;

            // Beklenen not sütunu yalnızca finali girilmemiş derslerde kullanılır
            satir.querySelector('[data-alan="beklenen"]').disabled = sinav !== null;

            var h = puan !== null ? harfBul(puan) : null;
            if (kesin !== null) {
                gercekAkts += akts;
                gercekAgirlik += akts * h.katsayi;
            } else {
                tumuKesin = false;
            }
            if (h) {
                tahminAkts += akts;
                tahminAgirlik += akts * h.katsayi;
                buDonem[satir.getAttribute('data-ders-id')] = { carpan: akts, katsayi: h.katsayi };
            }

            satir.querySelector('[data-sonuc="basari"]').textContent =
                puan === null ? '–' : String(puan).replace('.', ',') + (tahmini !== null ? '*' : '');
            satir.querySelector('[data-sonuc="harf"]').innerHTML = h ? harfEtiketi(h.harf, tahmini !== null) : '–';

            // Finalden gereken notlar
            var gerekenHucre = satir.querySelector('[data-sonuc="gereken"]');
            var gerekenler = sinav === null ? NotHesap.gerekenFinaller(K.harfler, A, g.vize, g.odev) : null;
            if (gerekenler) {
                var html = '';
                gerekenler.forEach(function (s) {
                    html += '<span class="gereken">' + s[0] + ': ' + (s[1] === null ? '✕' : s[1]) + '</span> ';
                });
                gerekenHucre.innerHTML = html;
            } else {
                gerekenHucre.textContent = '–';
            }

            sonuclar.push({ satir: satir, harf: h ? h.harf : null, tahmini: tahmini !== null });
        });

        var anoKesin = ortalama(gercekAgirlik, gercekAkts);
        var anoTahmin = ortalama(tahminAgirlik, tahminAkts);
        var agnoTahmin = tahminiAgno(buDonem);

        // Ders durumları: DC, dönem ortalaması 2,50 ve üzerindeyse geçer
        var dcDersler = [];
        sonuclar.forEach(function (s) {
            var hucre = s.satir.querySelector('[data-sonuc="durum"]');
            if (!s.harf) {
                hucre.textContent = '–';
                return;
            }
            var metin;
            if (['AA', 'BA', 'BB', 'CB', 'CC'].indexOf(s.harf) !== -1) {
                metin = 'Geçti';
            } else if (s.harf === 'DC') {
                dcDersler.push(s.satir.querySelector('strong').textContent);
                var ref = tumuKesin ? anoKesin : anoTahmin;
                metin = (tumuKesin || ref !== null) ? (ref >= K.dcSinir ? 'Geçti (DC)' : 'Kaldı (DC)') : 'Şartlı';
            } else {
                metin = 'Kaldı';
            }
            hucre.textContent = metin + (s.tahmini || (s.harf === 'DC' && !tumuKesin) ? ' (tahmini)' : '');
        });

        document.querySelector('[data-tahmini-ano]').textContent = yaz(anoTahmin);
        document.querySelector('[data-tahmini-agno]').textContent = yaz(agnoTahmin);

        // DC uyarısı
        var uyari = document.querySelector('[data-dc-uyari]');
        var refAno = tumuKesin ? anoKesin : anoTahmin;
        if (dcDersler.length && refAno !== null && refAno < K.dcSinir) {
            uyari.hidden = false;
            uyari.innerHTML = '<strong>DC uyarısı:</strong> ' + dcDersler.join(', ') +
                ' dersinde DC ' + (tumuKesin ? 'aldın' : 'alacak görünüyorsun') +
                ', ancak ' + (tumuKesin ? '' : 'tahmini ') + 'dönem ortalaman ' + yaz(refAno) +
                '. DC\'nin geçer sayılması için dönem ortalamasının en az 2,50 olması gerekiyor, aksi halde bu ders tekrar edilir.';
        } else {
            uyari.hidden = true;
        }
        return { ano: anoTahmin, agno: agnoTahmin };
    }

    document.querySelectorAll('.not-girdi').forEach(function (girdi) {
        girdi.addEventListener('input', hesapla);
    });
    hesapla();
    senaryoAraclari(satirlar, hesapla, yaz);
}

// Notlar sayfası "Senaryolar" kutusu: hızlı doldurma, hedef ortalama ve kayıtlı senaryolar.
// Yalnızca finali girilmemiş derslerin Beklenen kutularıyla çalışır; gerçek notlara dokunmaz.
function senaryoAraclari(satirlar, hesapla, yaz) {
    var kutu = document.querySelector('[data-senaryolar]');
    if (!kutu) {
        return;
    }
    var senaryolar = window.NOT_SENARYOLARI || [];

    function beklenenler() {
        var liste = [];
        satirlar.forEach(function (satir) {
            var girdi = satir.querySelector('[data-alan="beklenen"]');
            if (girdi && !girdi.disabled) {
                liste.push({ id: satir.getAttribute('data-kayit-id'), girdi: girdi });
            }
        });
        return liste;
    }

    function hepsiniDoldur(deger) {
        beklenenler().forEach(function (b) { b.girdi.value = deger; });
        return hesapla();
    }

    // Hızlı doldur
    kutu.querySelectorAll('[data-hizli-not]').forEach(function (dugme) {
        dugme.addEventListener('click', function () {
            hepsiniDoldur(dugme.getAttribute('data-hizli-not'));
            sonucYaz('');
        });
    });

    // Hedef ortalama: finali olmayan her dersten aynı X notu alınırsa hedefe ulaşılan en küçük X
    var sonuc = kutu.querySelector('[data-hedef-sonuc]');
    function sonucYaz(metin, hata) {
        sonuc.textContent = metin;
        sonuc.classList.toggle('hata-metni', !!hata);
    }
    kutu.querySelector('[data-hedef-hesapla]').addEventListener('click', function () {
        var tur = kutu.querySelector('[data-hedef-tur]').value;
        var hedef = parseFloat(String(kutu.querySelector('[data-hedef-deger]').value).replace(',', '.'));
        if (isNaN(hedef) || hedef < 0 || hedef > 4) {
            sonucYaz('Hedef 0,00 ile 4,00 arasında olmalı.', true);
            return;
        }
        var onceki = beklenenler().map(function (b) { return b.girdi.value; });
        for (var x = 0; x <= 100; x++) {
            var o = hepsiniDoldur(x)[tur];
            if (o !== null && o >= hedef - 1e-9) {
                sonucYaz('Finali olmayan her dersten en az ' + x + ' alırsan ' + tur.toUpperCase() + ' ' + yaz(o) +
                    ' olur. Beklenen kutuları buna göre dolduruldu.');
                return;
            }
        }
        beklenenler().forEach(function (b, i) { b.girdi.value = onceki[i]; });
        hesapla();
        sonucYaz('Her dersten 100 alsan bile ' + tur.toUpperCase() + ' ' + yaz(hedef) + ' olmuyor. ' +
            '(Vizesi ya da ödevi girilmemiş dersler hesaba katılamaz.)', true);
    });

    // Kayıtlı senaryoyu yükle / sil
    var secim = kutu.querySelector('[data-senaryo-sec]');
    var silFormu = kutu.querySelector('[data-senaryo-sil-formu]');
    function senaryoYukle() {
        var sn = senaryolar.filter(function (s) { return String(s.id) === secim.value; })[0];
        silFormu.hidden = !sn;
        if (!sn) {
            return;
        }
        silFormu.querySelector('[name="senaryo_id"]').value = sn.id;
        beklenenler().forEach(function (b) {
            b.girdi.value = Object.prototype.hasOwnProperty.call(sn.degerler, b.id) ? sn.degerler[b.id] : '';
        });
        hesapla();
        sonucYaz('"' + sn.ad + '" senaryosu yüklendi.');
    }
    if (secim) {
        secim.addEventListener('change', senaryoYukle);
        if (secim.value) {
            senaryoYukle();
        }
    }

    // Kaydederken Beklenen kutularındaki değerleri gönder
    var kaydetFormu = kutu.querySelector('[data-senaryo-kaydet-formu]');
    kaydetFormu.addEventListener('submit', function (olay) {
        var degerler = {};
        beklenenler().forEach(function (b) {
            if (b.girdi.value.trim() !== '') {
                degerler[b.id] = b.girdi.value.trim();
            }
        });
        if (!Object.keys(degerler).length) {
            olay.preventDefault();
            sonucYaz('Önce en az bir dersin Beklenen kutusuna not yaz.', true);
            return;
        }
        kaydetFormu.querySelector('[name="degerler"]').value = JSON.stringify(degerler);
    });
}
