<?php
/**
 * Rule-based intents. Edit this file to teach the bot new answers — no code changes needed.
 * Each intent: keywords that trigger it, and one or more possible replies (picked at random).
 * "{name}" is replaced with the visitor's remembered name (if known).
 * "{company}", "{email}", "{phone}", "{support_phone}", "{branch_phone}",
 * "{whatsapp}", "{address}", "{branch_address}", "{website}" come from config.php
 * (or the admin panel's saved settings). Business data verified from
 * https://aspiratechnology.in in Dec 2026 — do not invent prices/hours.
 */
return [
    [
        'id'       => 'greeting',
        'keywords' => ['hello', 'hi', 'hey', 'hii', 'namaste', 'good morning', 'good afternoon', 'good evening'],
        'responses' => [
            "Hello{name}! Welcome to {company}, Chennai. How can I help you — web design, app development, or digital marketing?",
            "Hi there{name}! Ask me about our services, contact details, office address, or WhatsApp.",
        ],
        'suggestions' => ['What services do you offer?', 'Show contact details', 'WhatsApp'],
    ],
    [
        'id'       => 'goodbye',
        'keywords' => ['bye', 'goodbye', 'see you', 'thank you bye'],
        'responses' => ["Goodbye{name}! Thanks for visiting {company}. Reach us anytime at {email} or WhatsApp {whatsapp}."],
    ],
    [
        'id'       => 'how_are_you',
        'keywords' => ['how are you', 'how r u', 'how is it going'],
        'responses' => [
            "I'm doing great, thanks! How can I help — a new website, an app, or marketing your business?",
            "Running smoothly! How can {company} help you today?",
        ],
    ],
    [
        'id'       => 'who_are_you',
        'keywords' => ['your name', 'who are you', 'what are you', 'are you human', 'are you a robot', 'are you ai'],
        'responses' => [
            "I'm {bot_name}, the virtual assistant for {company} — a web design, development and digital marketing company in Chennai with 17+ years of experience.",
            "I'm {bot_name} for {company}. I can share our services, contact details and office addresses instantly.",
        ],
        'suggestions' => ['About Aspira', 'Services', 'Contact'],
    ],
    [
        'id'       => 'about',
        'keywords' => ['about', 'about aspira', 'about us', 'your company', 'company profile', 'profile'],
        'responses' => [
            "{company} is a web design and application development company based in Chennai with 17+ years of experience. We build websites, web apps and mobile apps, and grow them with SEO, Google Ads and social media marketing.\n🌐 About us: {website}/about",
        ],
        'suggestions' => ['Services', 'Experience', 'Contact'],
    ],
    [
        'id'       => 'experience',
        'keywords' => ['experience', 'how old', 'how many years', 'years of', 'established', 'since when'],
        'responses' => [
            "{company} has 17+ years of strong web design and development experience in Chennai, serving businesses of all sizes.",
        ],
    ],
    [
        'id'       => 'help',
        'keywords' => ['help', 'what can you do', 'options', 'menu', "what u can do"],
        'responses' => [
            "I can help with:\n• Our services — web design, web apps, mobile apps, digital marketing\n• Contact details, WhatsApp, and office addresses (Chennai & Thanjavur)\n• Portfolio, careers and social media links\nType your question, or tap a suggestion below.",
        ],
        'suggestions' => ['Services', 'Mobile app development', 'Contact', 'WhatsApp'],
    ],
    [
        'id'       => 'thanks',
        'keywords' => ['thank', 'thanks', 'thx', 'great', 'awesome', 'nice', 'good job'],
        'responses' => ["You're welcome{name}! Anything else I can help with?", "Happy to help!"],
    ],
    [
        'id'       => 'services',
        'keywords' => ['service', 'what do you do', 'offer'],
        'responses' => [
            "{company} offers:\n🌐 Web Design — affordable, corporate, creative & responsive websites, e-commerce stores\n💻 Web App Development — custom & real-time web apps, React and PHP development\n📱 Mobile App Development — Android, iOS, hybrid & React Native apps\n📈 Digital Marketing — SEO (incl. AI-powered SEO), Google Ads, social media ads & marketing, reels creation, poster design\n🏷️ Domain & Hosting\nWhich service do you need?",
        ],
        'suggestions' => ['Web design', 'Mobile app development', 'SEO', 'Price'],
    ],
    [
        'id'       => 'web_design',
        'keywords' => ['web design', 'website design', 'responsive website', 'ecommerce website', 'e-commerce', 'corporate website', 'landing page'],
        'responses' => [
            "We design affordable, corporate, creative and fully responsive websites — fast-loading and SEO-optimised, including e-commerce platforms. Tell us about your business and we'll suggest the right approach.\n📞 {phone} · ✉️ {email}",
        ],
        'suggestions' => ['Price', 'Portfolio', 'Contact'],
    ],
    [
        'id'       => 'web_development',
        'keywords' => ['web development', 'web app', 'php development', 'react development', 'custom website', 'website development'],
        'responses' => [
            "Our web development team builds scalable websites and custom web applications — including real-time web apps, React apps and PHP development. Share your requirement at {email} for a free discussion.\n🌐 {website}/best-web-development-company-in-chennai",
        ],
        'suggestions' => ['Price', 'Mobile app development', 'Contact'],
    ],
    [
        'id'       => 'mobile_app',
        'keywords' => ['mobile app', 'android app', 'ios app', 'iphone app', 'app development', 'react native', 'hybrid app'],
        'responses' => [
            "We turn ideas into powerful mobile applications for Android and iOS — including hybrid and React Native apps — that engage users and grow your business.\n🌐 {website}/best-mobile-app-development-company-in-chennai\n📞 {phone} · 💬 WhatsApp: {whatsapp}",
        ],
        'suggestions' => ['Price', 'WhatsApp', 'Contact'],
    ],
    [
        'id'       => 'digital_marketing',
        'keywords' => ['digital marketing', 'marketing', 'google ads', 'social media', 'ads', 'reels', 'poster design'],
        'responses' => [
            "Our digital marketing services include SEO, Google Ads, social media ads & marketing, reels creation and poster design — result-driven strategies to grow your brand online.\n🌐 {website}/digital-marketing-company-in-chennai",
        ],
        'suggestions' => ['SEO services', 'Price', 'Contact'],
    ],
    [
        'id'       => 'seo',
        'keywords' => ['seo services', 'seo', 'search engine optimization', 'ranking', 'google ranking'],
        'responses' => [
            "We offer search engine optimisation, including AI-powered SEO strategies for faster rankings and sustainable online growth.",
        ],
        'suggestions' => ['Digital marketing', 'Price', 'Contact'],
    ],
    [
        'id'       => 'domain_hosting',
        'keywords' => ['domain', 'hosting', 'domain & hosting', 'domain and hosting'],
        'responses' => ["Yes — we provide domain registration and hosting along with your website. Ask us at {email} or call {phone}.\n🌐 More services: {website}/other-services"],
    ],
    [
        'id'       => 'other_services',
        'keywords' => ['other services', 'all services', 'poster design', 'reels creation', 'domain hosting'],
        'responses' => [
            "Beyond websites and apps, we also offer:\n• Domain & Hosting\n• Poster Design\n• Reels Creation\n• Google Ads & Social Media Marketing\n🌐 See all services: {website}/other-services",
        ],
        'suggestions' => ['Services', 'Contact'],
    ],
    [
        'id'       => 'blog',
        'keywords' => ['blog', 'blogs', 'articles', 'read your blog'],
        'responses' => ["Read our latest articles and guides on web design, development & marketing: 🌐 {website}/blog"],
    ],
    [
        'id'       => 'testimonials',
        'keywords' => ['testimonials', 'reviews', 'client reviews', 'what clients say'],
        'responses' => ["Here's what our clients say about {company}: 🌐 {website}/testimonials"],
        'suggestions' => ['Portfolio', 'Services'],
    ],
    [
        'id'       => 'privacy',
        'keywords' => ['privacy', 'privacy policy'],
        'responses' => ["You can read our Privacy Policy here: 🌐 {website}/privacy-policy"],
    ],
    [
        'id'       => 'terms',
        'keywords' => ['terms', 'terms and conditions', 'terms & conditions'],
        'responses' => ["Our Terms & Conditions are available here: 🌐 {website}/terms-conditions"],
    ],
    [
        'id'       => 'refund',
        'keywords' => ['refund', 'cancellation', 'cancel policy', 'refund policy'],
        'responses' => ["Please see our Refund & Cancellation Policy: 🌐 {website}/cancellation-policy"],
    ],
    [
        'id'       => 'area_pages',
        'keywords' => ['serve in my area', 'your area', 'in my locality', 'near me', 'areas you serve', 'service areas'],
        'responses' => [
            "Yes — we serve businesses across Chennai (Adyar, Anna Nagar, Velachery, Porur, Tambaram, OMR, Vadapalani, Guindy, Perambur & more) and Thanjavur. Just tell me your area — e.g. “web development in Adyar” — and I'll share your direct page link.",
        ],
        'suggestions' => ['Services', 'Contact'],
    ],
    [
        'id'       => 'price',
        'keywords' => ['price', 'cost', 'charge', 'fee', 'quote', 'how much', 'package'],
        'responses' => [
            "Pricing depends on your project's features and scope, so we quote individually — we don't list fixed prices on our website. Share your requirement at ✉️ {email} or WhatsApp {whatsapp} and we'll give you a free, no-obligation quote.",
        ],
        'suggestions' => ['Contact', 'WhatsApp', 'Services'],
    ],
    [
        'id'       => 'contact',
        'keywords' => ['contact', 'phone', 'call you', 'call', 'support', 'number', 'mobile'],
        'responses' => [
            "📞 Mobile: {phone}\n🎧 Support: {support_phone}\n✉️ Email: {email}\n💬 WhatsApp: {whatsapp}\n🌐 Website: {website}\n🌐 Contact page: {website}/contact",
        ],
        'suggestions' => ['WhatsApp', 'Head office address', 'Branch office'],
    ],
    [
        'id'       => 'whatsapp',
        'keywords' => ['whatsapp', 'wa', 'chat on whatsapp'],
        'responses' => ["Chat with us on WhatsApp 💬 {whatsapp} — we usually reply during business hours."],
    ],
    [
        'id'       => 'email',
        'keywords' => ['email', 'mail id', 'e-mail'],
        'responses' => ["Our email is ✉️ {email}. We usually reply within one business day."],
    ],
    [
        'id'       => 'location',
        'keywords' => ['where', 'location', 'address', 'direction', 'reach you', 'head office'],
        'responses' => [
            "📍 Head Office (Chennai): {address}\n📍 Branch Office (Thanjavur): {branch_address}",
        ],
        'suggestions' => ['Branch office', 'Contact'],
    ],
    [
        'id'       => 'branch',
        'keywords' => ['branch', 'thanjavur', 'branch office', 'than javur'],
        'responses' => [
            "📍 Our Thanjavur branch: {branch_address}\n📞 Mobile: {branch_phone} · 🎧 Support: {support_phone}",
        ],
    ],
    [
        'id'       => 'hours',
        'keywords' => ['open', 'close', 'timing', 'working hour', 'available', 'when are you open'],
        'responses' => [
            "Our website doesn't list fixed working hours, so please confirm before visiting: 📞 {phone} · 🎧 Support {support_phone} · 💬 {whatsapp} · ✉️ {email}.",
        ],
    ],
    [
        'id'       => 'website',
        'keywords' => ['website', 'your site', 'online presence'],
        'responses' => ["Visit us at 🌐 {website}"],
    ],
    [
        'id'       => 'portfolio',
        'keywords' => ['portfolio', 'projects', 'your work', 'samples', 'previous work'],
        'responses' => ["See our work on the portfolio page: {website}/portfolio — and read client testimonials at {website}/testimonials."],
        'suggestions' => ['Services', 'Contact'],
    ],
    [
        'id'       => 'careers',
        'keywords' => ['career', 'careers', 'job', 'jobs', 'hiring', 'vacancy', 'work with you'],
        'responses' => [
            "We post openings on our careers page: {website}/careers. You can also write to us at {email} with your profile.",
        ],
    ],
    [
        'id'       => 'social',
        'keywords' => ['social media links', 'facebook', 'instagram', 'linkedin', 'twitter', 'follow you'],
        'responses' => [
            "Follow {company}:\n• Facebook: https://www.facebook.com/aspiratechnologychennai/\n• Instagram: https://www.instagram.com/aspiratechnology\n• LinkedIn: https://www.linkedin.com/company/aspiratechnology\n• Twitter/X: https://twitter.com/aspiratech2022",
        ],
    ],
    [
        'id'       => 'enquiry',
        'keywords' => ['enquiry', 'inquiry', 'get a quote', 'start a project', 'new project', 'hire you'],
        'responses' => [
            "Great! Tell us about your project, or reach out directly:\n📞 {phone} · 🎧 Support {support_phone}\n✉️ {email} · 💬 WhatsApp {whatsapp}\n🌐 Enquiry page: {website}/enquiry",
        ],
        'suggestions' => ['Services', 'WhatsApp'],
    ],
    [
        'id'       => 'quote',
        'keywords' => ['quote', 'motivate', 'inspiration', 'motivation'],
        'responses' => [
            "\"The best way to predict the future is to invent it.\" — Alan Kay",
            "\"Simplicity is the soul of efficiency.\" — Austin Freeman",
            "\"First, solve the problem. Then, write the code.\" — John Johnson",
        ],
    ],
    [
        'id'       => 'owner',
        'keywords' => ['owner', 'developer', 'who made you', 'who created'],
        'responses' => ["I'm {bot_name} for {company}, Chennai — built with Core PHP by the Aspira Technology team."],
    ],
];
