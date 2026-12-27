=== سجل الضغطات (زاد) ===
Version: 1.0.1
Requires PHP: 7.4

تسجيل ضغطات الاتصال والواتساب (ونماذج الطلب) على السيرفر، مستقلاً عن GA4 ومانعات الإعلانات.

التركيب: Plugins → Add New → Upload Plugin → اختر zad-click-log.zip → Activate.
بعد التفعيل: قائمة «الضغطات» في لوحة التحكم، وعدّاد «📞 النهارده» في الشريط العلوي، وودجت في الرئيسية.
الجدول: {prefix}zad_leads. قاعدة المواقع: wp-content/uploads/zad-geo/ (تُنزَّل بعد دقيقة من التفعيل وتتحدث شهرياً).

الخصوصية: لا يُخزَّن عنوان IP (فقط hash بملح من wp_salt). تُحذف السجلات الأقدم من 12 شهراً.

الإسناد: IP Geolocation by DB-IP (https://db-ip.com) — DB-IP Lite تحت CC BY 4.0.
مكتبة MaxMind DB Reader (Apache-2.0) مرفقة في vendor/maxmind-db/.
