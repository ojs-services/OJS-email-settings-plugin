# OJS için E-posta Ayarları Eklentisi

[English](README.md) | **Türkçe**

E-posta gönderim ayarlarını (SMTP, PHP mail, Sendmail) doğrudan OJS yönetim panelinden yönetin; `config.inc.php` dosyasını düzenlemeniz gerekmez.

**OJS 3.3.x** için [OJS Services](https://ojs-services.com) tarafından geliştirilmiştir.

---

## Özellikler

- **Dergi bazında SMTP ayarı** — Her derginin kendi mail ayarı olabilir
- **Hazır servis ayarları** — Gmail, Yandex, Office 365 ve diğerleri için hızlı kurulum
- **Test e-postası** — Ayarlarınızı kullanıma almadan önce doğrulayın
- **Mail istatistikleri** — Bugün, son 7 gün ve son 30 günde gönderilen e-posta sayısı
- **OJS yönetim paneliyle bütünleşik** — Ayar sayfası standart OJS panel düzenini kullanır; menüde hızlı erişim bağlantısı bulunur
- **Role dayalı erişim** — Varsayılan olarak Site Yöneticileri ve Dergi Yöneticileri; dergi bazında ayarlanabilir (ayarlara hangi yönetici gruplarının erişeceğini seçin)
- **Gönderen adresi yönetimi** — Gmail, Yandex gibi sağlayıcılarla uyum için Gönderen/Yanıtla adresleri otomatik düzenlenir
- **Teslim edilebilirlik bilgisi** — SPF, DKIM, DMARC önerileri
- **Güvenli** — CSRF koruması, şifreli parola saklama, girdi doğrulama
- **İki dilli** — İngilizce ve Türkçe (başka diller için katkılarınızı bekleriz)
- **Çekirdek değişikliği yok** — OJS'i güncellemek güvenlidir

## Gereksinimler

- OJS 3.3.x
- PHP 7.4+ (PHP 8.1 uyumlu)

## Kurulum

1. Son sürümü [Releases](https://github.com/ojs-services/mailSettings/releases) sayfasından indirin
2. OJS panelinde **Ayarlar** → **Web Sitesi** → **Eklentiler** → **Yeni Bir Eklenti Yükle** yolunu izleyin
3. `.tar.gz` dosyasını yükleyin
4. Eklentiyi **Genel Eklentiler** listesinden etkinleştirin
5. Eklentinin **Ayarlar** bağlantısına tıklayın ya da menüdeki **E-posta Ayarları** bağlantısını kullanın

## Yapılandırma

### Hazır ayarlarla hızlı başlangıç

1. Eklenti ayarlarını açın
2. **Özel Mail Ayarlarını Kullan** seçeneğini işaretleyin
3. Bir hazır ayar seçin (Gmail, Yandex, Office 365 vb.)
4. E-posta adresinizi ve parolanızı girin
5. Kaydedin ve bir test e-postası gönderin

### Elle SMTP kurulumu

1. **Özel Mail Ayarlarını Kullan** seçeneğini işaretleyin
2. Gönderim yöntemi olarak **SMTP (Önerilen)** seçin
3. SMTP sunucusu, port, şifreleme ve kimlik bilgilerinizi girin
4. Kaydedin ve test edin

### Varsayılana dönmek

**OJS Varsayılan Yapılandırmasını Kullan** seçeneğini işaretleyip kaydedin. Sistem hemen `config.inc.php` ayarlarınıza döner.

## Nasıl çalışır

Özel ayarlar etkinken eklenti OJS'in e-posta gönderimini devralır: ayarlarınızla kendi gönderimini yapar. Eklenti devre dışıyken ya da varsayılan seçiliyken OJS eskisi gibi çalışır.

**Gönderen adresi:** Birçok SMTP sağlayıcısı (Gmail, Yandex), Gönderen adresi oturum açılan hesapla aynı değilse e-postayı reddeder. Eklenti Gönderen adresini SMTP hesabınıza göre düzenler ve asıl göndereni Yanıtla adresi olarak korur; böylece yanıtlar doğru kişiye ulaşır.

## Bilinen sınırlamalar

- **Zamanlanmış görevler / komut satırı (yalnız çok dergili kurulumlar):** Web isteği olmadan tetiklenen e-postalar (ör. `runScheduledTasks.php` ya da Acron eklentisinin gönderdiği hakem hatırlatmaları) dergi bilgisi taşımaz. **Tek dergili** kurulumda eklenti o derginin özel ayarlarını kullanır ve her şey çalışır. **Çok dergili** kurulumda bu e-postalar `config.inc.php` ayarlarıyla gönderilir; zamanlanmış görev e-postalarına ihtiyacınız varsa orada çalışan bir mail ayarı bulundurun.
- **Kayıtlı parola:** Eklentinin OJS dosya dizinindeki anahtar dosyası silinirse kayıtlı SMTP parolası okunamaz. Ayar sayfası bir uyarı gösterir; parolayı yeniden girmeniz yeterlidir. OJS dosya dizininizi her zamanki gibi yedekleyin.
- **Eski sürüme dönüp yeniden kurduktan sonra metinler:** Eski bir sürüme dönüp aynı yeni paketi yeniden kurduysanız ve eklentinin bazı metinleri eski görünüyorsa veri önbelleğini temizleyin (Yönetim → Önbellekteki Verileri Temizle).

## Sürüm notları

[CHANGELOG.md](CHANGELOG.md) dosyasına bakın.

## Destek

- **Sorun bildirimi:** [GitHub Issues](https://github.com/ojs-services/mailSettings/issues)
- **Danışmanlık:** [ojs-services.com](https://ojs-services.com)
- **E-posta:** info@ojs-services.com

## Katkı

Katkılarınızı bekleriz: sorun bildirebilir, özellik önerebilir ya da değişiklik gönderebilirsiniz. Çeviri katkıları özellikle değerlidir.

## Lisans

Bu eklenti [GNU Genel Kamu Lisansı v3.0](LICENSE) ile lisanslanmıştır.

---

[OJS Services](https://ojs-services.com) — Akademik dergiler için OJS barındırma, tema, eklenti ve danışmanlık hizmetleri.
