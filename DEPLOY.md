# Deploy guide: peytonghalib.com

> **Pehle parhein**
> - Poora flow (order, payout, refund, dispute) asal Stripe par abhi test nahi hua. Pehle **staging subdomain** par test keys ke saath test karein.
> - **Live site par test keys na lagayen**, warna asal customers payment nahi kar sakenge.
> - Server par **SSH ya terminal** aur **PHP 8.2+** chahiye.
> - Yeh file server par upload na karein. Is mein passwords ya secret keys na likhein.

---

## 1. Apne computer par

- [ ] Changes commit karein.
- [ ] `npm run build` chalayen.
- [ ] Check karein ke `public/hot` mojood **nahi**.
- [ ] **Poore project** ka zip banayen, sirf `public/` ka nahi.

**Zip mein yeh shamil na karein:**

| File / folder | Wajah |
|---|---|
| `.env` | Server ki apni `.env` hai |
| `storage/` | Server par asal files (seller documents waghera) isi mein hain |
| `bootstrap/cache/*.php` | Aap ke computer ka cache server ko tor sakta hai |
| `public/hot` | Is se live site ki CSS/JS band ho jati hai |
| `public/storage`, `public/public.zip` | Server par nahi chahiye; zip publicly download ho sakta hai |
| `node_modules/`, `.git/`, `tests/`, `.claude-flow/` | Sirf development ke liye |
| `deploy-cro.zip`, `deploy-files.txt`, `DEPLOY.md` | Server par nahi chahiye |
| `vendor/` | Sirf tab nikalein jab server par Composer ho |

`public/` ke bahar koi aur private file (keys, database dump) ho to use bhi nikal dein.

---

## 2. Server par backup

- [ ] **Database:** phpMyAdmin se export karein.
- [ ] **Files:** poore project folder ka backup lein, `.env` aur `storage/` samet.
- [ ] **`APP_KEY` kabhi na badlein**, warna encrypted data (jaise owner ki date of birth) nahi khulega.

---

## 3. Upload aur `.env`

```bash
php artisan down
```

Zip ko purane folder par extract karein. Phir `.env` mein check karein:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://peytonghalib.com

STRIPE_KEY=pk_live_...
STRIPE_SECRET=sk_live_...
STRIPE_SELLER_PRICE_ID=
STRIPE_WEBHOOK_SECRET=
STRIPE_CONNECT_WEBHOOK_SECRET=
```

- `STRIPE_SELLER_PRICE_ID` khali rakhein. Test wali ID live par **nahi** chalegi.
- Dono webhook secrets step 5 mein milenge.
- **Mail settings** sahi honi chahiye, warna chargeback ke alerts nahi pahunchenge.
- PHP settings: `upload_max_filesize=10M` ya zyada, aur `post_max_size=35M`.

---

## 4. Commands (isi order mein)

```bash
composer install --no-dev --optimize-autoloader --classmap-authoritative
php artisan config:clear
php artisan migrate --force
```

Server par Composer nahi ho to apne computer par project ki **alag copy** mein `composer install --no-dev --optimize-autoloader --classmap-authoritative` chalayen aur us ka `vendor/` upload karein.

### Sirf jab marketplace PEHLI DAFA live ja raha ho

> ⚠️ `MarketplaceSeeder` **asal data badalta hai.** Bina seller wale active products aur purane order items MiniMart ko, aur inactive products E19 Deli ko chale jate hain. Purane orders ke shipments bhi bante hain. Pehle backup pakka karein.

```bash
php artisan db:seed --class=MarketplaceCategorySeeder --force
php artisan db:seed --class=MarketplaceSeeder --force
php artisan storage:link
```

- [ ] Screen par aane wala seller password kisi mehfooz jagah save karein.
- [ ] MiniMart aur E19 Deli ke placeholder EIN aur owner details badlein.

Marketplace pehle se live hai to yeh poora section **chhor dein**.

---

## 5. Stripe setup

Pehle Stripe **live** dashboard mein check karein ke **Connect** aur **Identity** on hain.

```bash
php artisan stripe:setup --url=https://peytonghalib.com
```

- [ ] Output mein **`Stripe mode: LIVE`** likha ho.
- [ ] Screen par aane wali `STRIPE_WEBHOOK_SECRET=...` aur `STRIPE_CONNECT_WEBHOOK_SECRET=...` lines `.env` mein daalen.
- [ ] Yeh secrets kisi ke saath share na karein.

Yeh command seller plan ($19.99/month), billing portal aur dono webhooks banati hai.

Agar is URL ka webhook pehle se hath se bana ho to warning aayegi. Use Stripe se delete karke command dobara chalayen, aur purana secret naye se badlein.

---

## 6. Akhri steps

```bash
php artisan deploy:optimize
php artisan stripe:sync-documents
php artisan up
```

Baad mein jab bhi `.env` badlein:

```bash
php artisan config:cache
```

### Cron (hosting panel mein)

`/path/to/project` ki jagah apne server ka path likhein:

```cron
* * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
```

Is ke baghair payouts, auto-delivery aur documents ka rozana sync **nahi chalega**.

---

## 7. Deploy ke baad check

- [ ] Home, product, cart aur checkout pages CSS ke saath khulte hain.
- [ ] Admin mein **Sellers** aur **Disputes** pages khulte hain.
- [ ] Stripe › Webhooks mein dono endpoints ki deliveries **200** dikhati hain.
- [ ] `https://peytonghalib.com/.env` browser mein **nahi** khulta.
- [ ] Ek chhota asal order karke refund karein (Stripe processing fee aam tor par wapas nahi milti).
- [ ] `storage/logs/laravel.log` mein errors nahi.

---

## 8. Staging par poora test (live se pehle, test keys ke saath)

Staging par bhi step 3 se 6 tak karein, `APP_URL` aur `--url` mein staging ka address daal kar.

- [ ] Seller signup, $19.99 plan, business documents, bank
- [ ] Identity check, phir admin approval
- [ ] Buyer ka order aur payment
- [ ] Seller shipping mark kare, phir delivery
- [ ] Hold ke baad payout (`php artisan schedule:run` apne waqt par chalata hai; payout rozana 06:00 baje)
- [ ] Refund
- [ ] Test card `4000000000000259` se dispute: payout rukna chahiye aur admin ko email aani chahiye

---

## 9. Masla ho to (wapas purana version)

1. `php artisan down`
2. Backup ke baad aaye **naye orders pehle export** karein, warna restore se mit sakte hain.
3. Files **aur** database dono ka backup wapas lagayen.
4. `php artisan config:clear`, phir `php artisan up`
5. Stripe mein naye webhooks check karein; purana code naye events ko handle nahi karta.
