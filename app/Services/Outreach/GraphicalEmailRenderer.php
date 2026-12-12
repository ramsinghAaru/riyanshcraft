<?php

namespace App\Services\Outreach;

use App\Models\EmailTemplate;
use App\Models\EmailUnsubscribe;
use App\Models\SellerLead;

class GraphicalEmailRenderer
{
    public const TARGET_SELLER_CATEGORIES = [
        'Macramé Manufacturers',
        'Wooden Craft Manufacturers',
        'Handmade Product Sellers',
        'Home Decor Businesses',
        'Bamboo and Cane Craft Sellers',
        'Handmade Gift Manufacturers',
        'Artificial Flower and Decorative Product Businesses',
        'Ceramic and Pottery Businesses',
        'Handloom and Textile Sellers',
        'Home Accessories Manufacturers',
        'Small Manufacturers and Wholesalers',
        'Indian Artisan Businesses',
    ];

    /**
     * Ensure at least one rich graphical bilingual vendor invitation template exists.
     */
    public function ensureDefaultTemplates(?int $userId = null): EmailTemplate
    {
        $existing = EmailTemplate::where('slug', 'riyansh-vendor-invitation-graphical')->first();
        if ($existing) {
            return $existing;
        }

        return EmailTemplate::create([
            'slug' => 'riyansh-vendor-invitation-graphical',
            'name' => 'RIYANSH LIVING — Graphical Seller Onboarding Invitation (EN + HI)',
            'category_scope' => 'all',
            'language' => 'bilingual',
            'is_default' => true,
            'is_active' => true,
            'created_by' => $userId,
            'subject_en' => 'Sell {{product_category}} across India on RIYANSH LIVING — Open Your Studio',
            'subject_hi' => 'RIYANSH LIVING पर {{business_name}} का ऑनलाइन स्टोर खोलें और पूरे भारत में बेचें',
            'html_body_en' => $this->defaultHtmlTemplateEn(),
            'text_body_en' => $this->defaultTextTemplateEn(),
            'html_body_hi' => $this->defaultHtmlTemplateHi(),
            'text_body_hi' => $this->defaultTextTemplateHi(),
        ]);
    }

    /**
     * Render final HTML, plain text, and subject for a given lead & language.
     *
     * @return array{subject: string, html_body: string, text_body: string}
     */
    public function renderForLead(
        SellerLead $lead,
        string $language = 'en',
        ?EmailTemplate $template = null,
        ?string $customSubject = null,
        ?string $personalizedIntro = null,
        string $attributionCode = ''
    ): array {
        $lang = $language === 'hi' ? 'hi' : 'en';
        $tpl = $template ?: $this->ensureDefaultTemplates();

        $appUrl = rtrim((string) config('app.url', 'https://riyanshliving.in'), '/');
        if (str_contains($appUrl, 'localhost') || str_contains($appUrl, '127.0.0.1')) {
            $appUrl = 'https://riyanshliving.in';
        }

        $regUrl = $appUrl . '/register/vendor' . ($attributionCode !== '' ? '?lead_ref=' . urlencode($attributionCode) : '');
        $unsubToken = EmailUnsubscribe::generateTokenForLead($lead);
        $unsubUrl = $appUrl . '/unsubscribe/' . urlencode($unsubToken);

        $category = $lead->product_category ?: 'Handmade & Home Decor';
        $ownerOrTeam = $lead->owner_name ?: ($lead->business_name . ' Team');
        $location = trim(implode(', ', array_filter([$lead->city, $lead->state]))) ?: 'India';

        $introDefault = $lang === 'hi'
            ? "हमने {$location} में {$lead->business_name} ({$category}) के उत्कृष्ट कार्य के बारे में जाना। हम आपको RIYANSH LIVING पर अपना डिजिटल सेलर स्टोर शुरू करने के लिए सादर आमंत्रित करते हैं।"
            : "We discovered {$lead->business_name} ({$category}) from {$location} and would love to invite your studio to launch an online storefront on RIYANSH LIVING.";

        $vars = [
            '{{business_name}}' => e($lead->business_name),
            '{{owner_name}}' => e($ownerOrTeam),
            '{{product_category}}' => e($category),
            '{{city}}' => e($lead->city ?: 'India'),
            '{{state}}' => e($lead->state ?: 'India'),
            '{{location}}' => e($location),
            '{{personalized_intro}}' => nl2br(e(trim((string) $personalizedIntro) !== '' ? $personalizedIntro : $introDefault)),
            '{{personalized_intro_plain}}' => strip_tags(trim((string) $personalizedIntro) !== '' ? $personalizedIntro : $introDefault),
            '{{registration_url}}' => e($regUrl),
            '{{registration_url_raw}}' => $regUrl,
            '{{marketplace_url}}' => e($appUrl . '/'),
            '{{unsubscribe_url}}' => e($unsubUrl),
            '{{unsubscribe_url_raw}}' => $unsubUrl,
            '{{sender_company}}' => e('RIYANSH TECH SOLUTIONS — RIYANSH LIVING'),
            '{{sender_address}}' => e('14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh, India'),
        ];

        $subjectRaw = $customSubject ?: ($lang === 'hi' ? ($tpl->subject_hi ?: $tpl->subject_en) : $tpl->subject_en);
        $htmlRaw = $lang === 'hi' ? ($tpl->html_body_hi ?: $tpl->html_body_en) : $tpl->html_body_en;
        $textRaw = $lang === 'hi' ? ($tpl->text_body_hi ?: $tpl->text_body_en) : $tpl->text_body_en;

        $plainVars = [
            '{{business_name}}' => $lead->business_name,
            '{{owner_name}}' => $ownerOrTeam,
            '{{product_category}}' => $category,
            '{{city}}' => $lead->city ?: 'India',
            '{{state}}' => $lead->state ?: 'India',
            '{{location}}' => $location,
            '{{personalized_intro}}' => $vars['{{personalized_intro_plain}}'],
            '{{registration_url}}' => $regUrl,
            '{{marketplace_url}}' => $appUrl . '/',
            '{{unsubscribe_url}}' => $unsubUrl,
            '{{sender_company}}' => 'RIYANSH TECH SOLUTIONS — RIYANSH LIVING',
            '{{sender_address}}' => '14 Ahirkhedi, Hawabangla, Indore, Madhya Pradesh, India',
        ];

        return [
            'subject' => mb_substr(strtr($subjectRaw, $plainVars), 0, 240),
            'html_body' => strtr($htmlRaw, $vars),
            'text_body' => strtr($textRaw, $plainVars),
        ];
    }

    public function defaultHtmlTemplateEn(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>RIYANSH LIVING Vendor Invitation</title>
</head>
<body style="margin:0;padding:0;background-color:#F5EFE6;font-family:'Segoe UI',Arial,sans-serif;color:#1B1C1C;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F5EFE6;padding:24px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #E6DDD0;">
          <!-- Graphical Brand Hero Header -->
          <tr>
            <td style="background:linear-gradient(135deg,#10271D 0%,#2E4F3E 100%);padding:32px 28px;text-align:center;">
              <div style="display:inline-block;padding:6px 14px;border-radius:999px;background-color:rgba(255,255,255,0.14);color:#F7E9D4;font-size:11px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;">
                ARTISAN &amp; MANUFACTURER PARTNER INVITATION
              </div>
              <h1 style="margin:14px 0 6px;font-size:28px;line-height:1.2;color:#FFFFFF;font-family:Georgia,serif;">RIYANSH LIVING</h1>
              <p style="margin:0;font-size:13px;color:#CEE9D9;">India's Curated Marketplace for Handmade, Wooden, Macramé, Home Decor &amp; Gifting</p>
            </td>
          </tr>

          <!-- Greeting & Personalized Story -->
          <tr>
            <td style="padding:28px 28px 14px;">
              <p style="margin:0 0 10px;font-size:15px;font-weight:600;color:#10271D;">Namaste {{owner_name}},</p>
              <p style="margin:0 0 16px;font-size:14px;line-height:1.65;color:#3D352E;">
                {{personalized_intro}}
              </p>
              <div style="background:#FAF6F0;border-left:4px solid #765438;padding:12px 16px;border-radius:8px;font-size:13px;color:#4E4135;">
                <strong>Selected Showcase Category:</strong> {{product_category}} &nbsp;|&nbsp; <strong>Region:</strong> {{location}}
              </div>
            </td>
          </tr>

          <!-- 4 Graphical Feature Cards -->
          <tr>
            <td style="padding:10px 24px 18px;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="6">
                <tr>
                  <td width="50%" valign="top">
                    <div style="background:#FCF9F5;border:1px solid #E6DDD0;border-radius:12px;padding:14px;height:100%;">
                      <div style="font-size:20px;margin-bottom:6px;">🏪</div>
                      <div style="font-size:13px;font-weight:700;color:#10271D;margin-bottom:4px;">Dedicated Online Store</div>
                      <div style="font-size:12px;line-height:1.5;color:#5C4D40;">Get your own branded digital storefront URL showcase for your workshop or brand.</div>
                    </div>
                  </td>
                  <td width="50%" valign="top">
                    <div style="background:#FCF9F5;border:1px solid #E6DDD0;border-radius:12px;padding:14px;height:100%;">
                      <div style="font-size:20px;margin-bottom:6px;">📦</div>
                      <div style="font-size:13px;font-weight:700;color:#10271D;margin-bottom:4px;">Easy Catalog &amp; Bulk Upload</div>
                      <div style="font-size:12px;line-height:1.5;color:#5C4D40;">List products effortlessly via Vendor Studio with auto SEO &amp; Excel templates.</div>
                    </div>
                  </td>
                </tr>
                <tr>
                  <td width="50%" valign="top">
                    <div style="background:#FCF9F5;border:1px solid #E6DDD0;border-radius:12px;padding:14px;height:100%;">
                      <div style="font-size:20px;margin-bottom:6px;">🚚</div>
                      <div style="font-size:13px;font-weight:700;color:#10271D;margin-bottom:4px;">Pan-India Courier &amp; Orders</div>
                      <div style="font-size:12px;line-height:1.5;color:#5C4D40;">One-click 4×6 shipping labels, live AWB tracking, and doorstep pickup across India.</div>
                    </div>
                  </td>
                  <td width="50%" valign="top">
                    <div style="background:#FCF9F5;border:1px solid #E6DDD0;border-radius:12px;padding:14px;height:100%;">
                      <div style="font-size:20px;margin-bottom:6px;">🏦</div>
                      <div style="font-size:13px;font-weight:700;color:#10271D;margin-bottom:4px;">Direct Bank Payouts</div>
                      <div style="font-size:12px;line-height:1.5;color:#5C4D40;">₹0 monthly fee, transparent settlement calculation, and direct bank transfers.</div>
                    </div>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- Graphical Primary CTA -->
          <tr>
            <td align="center" style="padding:10px 28px 28px;">
              <a href="{{registration_url}}" style="display:inline-block;background-color:#765438;color:#FFFFFF;text-decoration:none;font-size:15px;font-weight:700;padding:14px 32px;border-radius:999px;letter-spacing:0.3px;">
                Register as a Seller &amp; Start Selling →
              </a>
              <p style="margin:12px 0 0;font-size:12px;color:#6B5B4D;">
                Or explore the marketplace: <a href="{{marketplace_url}}" style="color:#10271D;font-weight:600;">{{marketplace_url}}</a>
              </p>
            </td>
          </tr>

          <!-- Legal Identity & Unsubscribe Footer -->
          <tr>
            <td style="background:#FAF6F0;border-top:1px solid #E6DDD0;padding:18px 28px;font-size:11px;line-height:1.6;color:#6B5B4D;text-align:center;">
              <div style="font-weight:700;color:#2C241E;">{{sender_company}}</div>
              <div>{{sender_address}}</div>
              <div style="margin-top:6px;">
                Sent to {{business_name}} based on public B2B trade listing. If you prefer not to receive seller invitations,
                <a href="{{unsubscribe_url}}" style="color:#765438;text-decoration:underline;font-weight:600;">Unsubscribe here</a>.
              </div>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }

    public function defaultHtmlTemplateHi(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>RIYANSH LIVING विक्रेता आमंत्रण</title>
</head>
<body style="margin:0;padding:0;background-color:#F5EFE6;font-family:'Segoe UI',Arial,sans-serif;color:#1B1C1C;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F5EFE6;padding:24px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;background:#FFFFFF;border-radius:16px;overflow:hidden;border:1px solid #E6DDD0;">
          <tr>
            <td style="background:linear-gradient(135deg,#10271D 0%,#2E4F3E 100%);padding:32px 28px;text-align:center;">
              <div style="display:inline-block;padding:6px 14px;border-radius:999px;background-color:rgba(255,255,255,0.14);color:#F7E9D4;font-size:11px;font-weight:700;letter-spacing:1.2px;">
                भारतीय कारीगर एवं निर्माता पार्टनर आमंत्रण
              </div>
              <h1 style="margin:14px 0 6px;font-size:28px;line-height:1.2;color:#FFFFFF;font-family:Georgia,serif;">RIYANSH LIVING</h1>
              <p style="margin:0;font-size:13px;color:#CEE9D9;">हैंडमेड, वुडन क्राफ्ट, मैक्रैमे, होम डेकोर और गिफ्टिंग का भरोसेमंद भारतीय मार्केटप्लेस</p>
            </td>
          </tr>

          <tr>
            <td style="padding:28px 28px 14px;">
              <p style="margin:0 0 10px;font-size:15px;font-weight:600;color:#10271D;">नमस्ते {{owner_name}},</p>
              <p style="margin:0 0 16px;font-size:14px;line-height:1.7;color:#3D352E;">
                {{personalized_intro}}
              </p>
              <div style="background:#FAF6F0;border-left:4px solid #765438;padding:12px 16px;border-radius:8px;font-size:13px;color:#4E4135;">
                <strong>कैटेगरी:</strong> {{product_category}} &nbsp;|&nbsp; <strong>स्थान:</strong> {{location}}
              </div>
            </td>
          </tr>

          <tr>
            <td style="padding:10px 24px 18px;">
              <table role="presentation" width="100%" cellspacing="0" cellpadding="6">
                <tr>
                  <td width="50%" valign="top">
                    <div style="background:#FCF9F5;border:1px solid #E6DDD0;border-radius:12px;padding:14px;">
                      <div style="font-size:20px;margin-bottom:6px;">🏪</div>
                      <div style="font-size:13px;font-weight:700;color:#10271D;margin-bottom:4px;">अपना ऑनलाइन सेलर स्टोर</div>
                      <div style="font-size:12px;line-height:1.5;color:#5C4D40;">अपने ब्रांड नाम के साथ वेबसाइट और मोबाइल ऐप पर खुद का शॉप पेज पाएं।</div>
                    </div>
                  </td>
                  <td width="50%" valign="top">
                    <div style="background:#FCF9F5;border:1px solid #E6DDD0;border-radius:12px;padding:14px;">
                      <div style="font-size:20px;margin-bottom:6px;">📦</div>
                      <div style="font-size:13px;font-weight:700;color:#10271D;margin-bottom:4px;">आसान प्रोडक्ट लिस्टिंग</div>
                      <div style="font-size:12px;line-height:1.5;color:#5C4D40;">सिंगल व Excel बल्क अपलोड और ऑटो SEO के साथ मिनटों में प्रोडक्ट लाइव करें।</div>
                    </div>
                  </td>
                </tr>
                <tr>
                  <td width="50%" valign="top">
                    <div style="background:#FCF9F5;border:1px solid #E6DDD0;border-radius:12px;padding:14px;">
                      <div style="font-size:20px;margin-bottom:6px;">🚚</div>
                      <div style="font-size:13px;font-weight:700;color:#10271D;margin-bottom:4px;">पूरे भारत में डिलीवरी</div>
                      <div style="font-size:12px;line-height:1.5;color:#5C4D40;">4×6 शिपिंग लेबल, लाइव कूरियर ट्रैकिंग और देश भर के ग्राहकों तक सीधी पहुँच।</div>
                    </div>
                  </td>
                  <td width="50%" valign="top">
                    <div style="background:#FCF9F5;border:1px solid #E6DDD0;border-radius:12px;padding:14px;">
                      <div style="font-size:20px;margin-bottom:6px;">🏦</div>
                      <div style="font-size:13px;font-weight:700;color:#10271D;margin-bottom:4px;">सीधा बैंक पेआउट</div>
                      <div style="font-size:12px;line-height:1.5;color:#5C4D40;">₹0 मासिक शुल्क, पारदर्शी हिसाब और सीधे बैंक खाते में ट्रांसफर।</div>
                    </div>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <tr>
            <td align="center" style="padding:10px 28px 28px;">
              <a href="{{registration_url}}" style="display:inline-block;background-color:#765438;color:#FFFFFF;text-decoration:none;font-size:15px;font-weight:700;padding:14px 32px;border-radius:999px;">
                विक्रेता के रूप में रजिस्टर करें और उत्पाद बेचें →
              </a>
              <p style="margin:12px 0 0;font-size:12px;color:#6B5B4D;">
                वेबसाइट देखें: <a href="{{marketplace_url}}" style="color:#10271D;font-weight:600;">{{marketplace_url}}</a>
              </p>
            </td>
          </tr>

          <tr>
            <td style="background:#FAF6F0;border-top:1px solid #E6DDD0;padding:18px 28px;font-size:11px;line-height:1.6;color:#6B5B4D;text-align:center;">
              <div style="font-weight:700;color:#2C241E;">{{sender_company}}</div>
              <div>{{sender_address}}</div>
              <div style="margin-top:6px;">
                यदि आप आगे विक्रेता आमंत्रण ईमेल प्राप्त नहीं करना चाहते, तो यहाँ क्लिक करें:
                <a href="{{unsubscribe_url}}" style="color:#765438;text-decoration:underline;font-weight:600;">Unsubscribe करें</a>
              </div>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }

    public function defaultTextTemplateEn(): string
    {
        return <<<'TEXT'
Namaste {{owner_name}},

{{personalized_intro}}

Marketplace Highlights for {{business_name}} ({{product_category}}):
- Dedicated Online Seller Store on RIYANSH LIVING
- Easy Single & Excel Bulk Product Listing
- Pan-India Order Management & Courier Dispatch
- Zero Monthly Subscription & Direct Bank Transfers

Register & start selling across India:
{{registration_url}}

Visit Marketplace: {{marketplace_url}}

---
{{sender_company}}
{{sender_address}}
Unsubscribe: {{unsubscribe_url}}
TEXT;
    }

    public function defaultTextTemplateHi(): string
    {
        return <<<'TEXT'
नमस्ते {{owner_name}},

{{personalized_intro}}

RIYANSH LIVING पर {{business_name}} ({{product_category}}) के लिए मुख्य लाभ:
- आपका खुद का ऑनलाइन सेलर स्टोरफ्रंट
- आसान प्रोडक्ट लिस्टिंग और बल्क अपलोड सुविधा
- पूरे भारत में ऑर्डर और कूरियर डिलीवरी मैनेजमेंट
- ₹0 मासिक शुल्क और सीधा बैंक पेआउट

आज ही विक्रेता रजिस्ट्रेशन करें:
{{registration_url}}

मार्केटप्लेस देखें: {{marketplace_url}}

---
{{sender_company}}
{{sender_address}}
ईमेल बंद करने (Unsubscribe) के लिए लिंक: {{unsubscribe_url}}
TEXT;
    }
}
