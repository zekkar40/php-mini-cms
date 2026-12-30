# Mini CMS - Çok Yazarlı Blog Sistemi

Zekeriya Umut Kar & Nisa Kara  
Teknoloji: PHP & SQLite (PDO)

## Özellikler
- Yazar, editör ve yönetici rolleri (RBAC)
- Taslak → onay → yayın / red akışı
- Çoktan çoğa etiketleme, arama, sayfalama ve SEO dostu URL (slug)
- CSRF koruması, prepared statement (PDO), şifre hashleme ve giriş deneme limiti

## Çalıştırma
Üst klasördeki `BASLAT.bat` dosyasına çift tıklayın (64 bit Windows). Kurulum gerekmez.

## Test Hesapları
| Kullanıcı | Şifre | Rol |
|---|---|---|
| admin | Admin123! | Yönetici |
| editor | Editor123! | Editör |
| yazar | Yazar123! | Yazar |

> Not: Bu şifreler yalnızca yerel demo ortamı içindir.
