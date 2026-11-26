# ليلتي | MY NIGHT — Laylaty Next Experience v1.1

**نسخة تطوير مستقلة قابلة للتوسع؛ ليست جاهزة للإنتاج ولا تتضمن دفعًا حقيقيًا أو تأكيد حجز موارد.**

**جديد v1.1:** كتالوج متاجر، طلبات خدمات مرتبطة بالمناسبة والمهام، لوحة متابعة للتاجر والعميل، بحث وتصنيف متاجر، حالات الطلب الآمنة، منع تكرار الطلبات، واختبارات جديدة. اقرأ `DEVELOPMENT_V1_1.md` و`QUALITY_V1_1.md` قبل التشغيل.

## ما الذي يعمل في الكود عند اكتمال إعداد الخادم وقاعدة البيانات؟

- تسجيل عميل ببريد إلكتروني وكلمة مرور قوية؛ توليد رقم عضوية `LY-000000001`.
- تسجيل الدخول والخروج بجلسة Laravel محمية مع CSRF، وواجهات API عبر Sanctum.
- إنشاء مناسبة، وإضافة مهام مقترحة لها حسب النوع، وإضافة مهام يدوية وتغيير حالتها وترتيبها بالسحب والإفلات.
- دعوة عضو برقم العضوية؛ عدم إتاحة مشاهدة المناسبة له إلا بعد القبول؛ صلاحية القراءة للمشارك دون التعديل؛ عدم عرض الميزانية الخاصة للمدعوين.
- عرض أقسام الأنشطة والمتاجر المعتمدة فقط، مع البحث وتصنيف المتاجر وصفحات كتالوج عامة وإدارة كتالوج التاجر.
- تقديم طلب إنشاء متجر من التاجر، وإبقاؤه `pending`، مع رفع مستند تحقق بصيغة PDF أو صورة في تخزين خاص، دون نشر تلقائي.
- إرسال طلب خدمة مرتبط بمناسبة ومهمة، متابعة حالته لدى العميل والمتجر، وتحديث المهمة عند قبول الخدمة؛ دون تأكيد توافر أو دفع.
- اختبارات Laravel Feature لعزل المناسبة والمتجر والمستندات والصلاحيات والطلبات وحالاتها.

## تنظيم الحزمة

```text
api-overlay/        ملفات Laravel التي تُنسخ إلى مشروع Laravel نظيف
frontend/           React + TypeScript + Vite (RTL)
scripts/            مساعد تثبيت في **مجلد runtime جديد فقط**
backend.env.example نموذج .env تجريبي؛ لا يحتوي أسرارًا
archive-reference/  توضيح سبب عدم إعادة استخدام ترحيلات Supabase القديمة
ARCHITECTURE.md      ملخص العزل والحدود الحالية
TESTING.md           فحوص التحقق قبل الإنتاج
```

**مهم:** هذه حزمة `Laravel overlay` وليست مشروع Laravel كاملًا مع `vendor/`. يتطلب تشغيلها PHP 8.3+، وComposer، وNode.js، وMySQL، مع اتصال إنترنت لتنزيل الاعتماديات. لا ترفعها إلى Bluehost مباشرة كنظام جاهز.

## التشغيل المحلي — على نسخة جديدة فقط

1. فك ضغط الملف في مجلد جديد مستقل عن تطبيق ليلتي الحالي والنسخ الاحتياطية.
2. ثبت PHP 8.3+، Composer 2، Node.js 20+ وMySQL.
3. من مجلد الحزمة شغّل `bash scripts/install-local.sh` على Linux/macOS أو `powershell -ExecutionPolicy Bypass -File scripts/install-local.ps1` على Windows. **السكريبت ينشئ runtime جديدًا، ويوقف التشغيل إن وجد مسبقًا، ولا يشغّل migrations أو seeding.**
4. افتح `runtime/backend/.env`، وأدخل بيانات قاعدة **جديدة فارغة تجريبية** باسم `laylaty_next_test` (لا تستخدم قاعدة الموقع الحالي). لا تضع كلمات المرور في Git.
5. شغّل `cd runtime/backend` ثم `php artisan key:generate`.
6. **بعد مراجعة بيانات الاتصال والتأكد من وجود نسخة احتياطية وموافقتك على ترحيلات القاعدة التجريبية** فقط، شغّل `php artisan migrate` ثم `php artisan db:seed --class=FoundationSeeder`.
7. اختبر API من مجلد `runtime/backend`: `php artisan test --filter=Laylaty`.
8. شغّل API محليًا: `php artisan serve --host=127.0.0.1 --port=8000`.
9. من نافذة أخرى: `cd frontend` ثم `npm install` ثم `npm run dev`، وافتح `http://127.0.0.1:5173`.
10. للبناء الإنتاجي المستقبلي: `npm run build` بعد نجاح الاختبارات، مع تعطيل `APP_DEBUG` وإعداد البنية الآمنة والخادم المنفصل.

### إعدادات محلية مهمة

- منفذ الواجهة `5173`، ومنفذ API `8000`، ويُستخدم proxy داخل Vite لكي تبقى الكوكيز وCSRF على نفس المضيف المحلي.
- `APP_URL` و`SANCTUM_STATEFUL_DOMAINS` محددان في `backend.env.example` لعنوان `127.0.0.1`. استخدم المضيف نفسه للواجهة والخادم؛ لا تخلط `localhost` مع `127.0.0.1`.
- لا تنشئ نطاقًا جديدًا ولا تربط بوابة دفع، ولا تنفّذ migrations على قاعدة إنتاجية.
- **الشعار المستخدم في الواجهة الحالية نص مؤقت** يحمل اسم «ليلتي» و`MY NIGHT`؛ يجب إدراج ملف الشعار الأصلي عالي الدقة دون إعادة رسمه عند توفره.
- أعمدة الميزانية تخطيطية فقط؛ **لا توجد محفظة مالية حقيقية أو أموال يحتفظ بها النظام**.
- القاعات نشاط `hall` مستقل عن أي POS، ولم يُنفّذ محرك POS في هذا الإصدار.

## مسارات أساسية

| العملية | API |
|---|---|
| تسجيل حساب | `POST /auth/register` |
| تسجيل دخول | `POST /auth/login` |
| الحصول على الجلسة | `GET /api/v1/me` |
| قائمة المناسبات | `GET /api/v1/events` |
| إنشاء مناسبة وقوالب مهام | `POST /api/v1/events` |
| إضافة مهمة | `POST /api/v1/events/{event}/tasks` |
| تغيير ترتيب المهام | `PUT /api/v1/events/{event}/tasks/order` |
| دعوة عضو | `POST /api/v1/events/{event}/invitations` |
| قبول دعوة | `POST /api/v1/invitations/{invitation}/accept` |
| عرض المتاجر المعتمدة | `GET /api/v1/stores?activity=flowers` |
| تقديم طلب متجر | `POST /api/v1/my/stores` |
| رفع مستند تاجر | `POST /api/v1/my/stores/{store}/documents` |
| عرض تفاصيل متجر معتمد | `GET /api/v1/stores/{slug}` |
| كتالوج متجر خاص | `GET/POST /api/v1/my/stores/{store}/catalog` |
| إرسال طلب خدمة | `POST /api/v1/requests` |
| طلبات العميل | `GET /api/v1/requests` |
| طلبات المتجر | `GET /api/v1/my/stores/{store}/requests` |
| تغيير حالة طلب متجر | `PATCH /api/v1/my/stores/{store}/requests/{serviceRequest}/status` |

## القيود المعروفة

هذه ليست منصة مالية جاهزة أو تطبيق iOS/Android. لا يتوفر حتى الآن اعتماد إداري للمتاجر، الكاشير، الفواتير الضريبية، حجوزات القاعات المتزامنة، المحافظ المالية، إدارة الفروع التفصيلية، البحث المتقدم، ولا ربط التطبيق القديم.

نجح GitHub Actions في إجراء **24 اختبار Laravel (83 تحققًا) على SQLite مؤقتة** ونجح **بناء React/TypeScript**. لم يتم بعد اختبار MySQL أو تشغيل نسخة staging أو الإنتاج؛ راجع `QUALITY_V1_1.md` و`TESTING.md`.


## Laylaty Next v1.2 — Scheduling & Branch Operations

- Merchant calendar at `/merchant/stores/:id/schedule`: branch selection, appointment resources, conflict checks, rescheduling and audit log with employee number.
- Accepted service requests can be assigned to one confirmed appointment; a customer sees their appointments at `/appointments`.
- Staff join only after accepting a membership-number invitation; branch-scoped scheduling permissions.
- Appointments are booked in `Asia/Riyadh` local time and stored as UTC. This MVP shows occupied slots **only**, not independently verified opening hours.
- Halls retain their **separate program**; no real payments or POS transactions are made.
- Isolated GitHub Actions run 45815805405 passed **36 Laravel tests / 129 assertions on SQLite** and **36 / 129 on MySQL 8**, and React/TypeScript compiled successfully.
- See `DEVELOPMENT_V1_2.md` and `QUALITY_V1_2.md` for deployment gates. No production migrations or live deployments.
