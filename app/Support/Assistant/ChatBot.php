<?php

namespace App\Support\Assistant;

use App\Models\Order;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\PageType;
use App\Support\Catalog;
use App\Support\Money;
use App\Support\RichText;
use App\Support\ShopSettings;
use Illuminate\Support\Str;

/**
 * Built-in chatbot: no API, no subscription. It recognises what the visitor asks (the shop's own question/answer
 * rules first, then delivery, payment, returns, contact, order tracking, products) and answers from the shop
 * settings and the database. Order details are only given for a number + matching phone, or a logged-in account.
 */
class ChatBot
{
    /** @var array<string, list<string>> */
    private const INTENTS = [
        'delivery' => ['livraison', 'livrer', 'livre', 'delai', 'expedition', 'expedier', 'frais de port', 'frais', 'delivery', 'shipping'],
        'payment' => ['paiement', 'payer', 'payement', 'mobile money', 'wave', 'orange money', 'mtn', 'moov', 'cash', 'carte', 'especes', 'a la livraison', 'payment', 'pay'],
        'returns' => ['retour', 'retourner', 'rembours', 'echange', 'echanger', 'garantie', 'defectueux', 'return', 'refund'],
        'contact' => ['contact', 'telephone', 'appeler', 'numero', 'adresse', 'email', 'mail', 'joindre', 'localisation', 'boutique physique'],
        'human' => ['conseiller', 'humain', 'agent', 'parler a quelqu', 'whatsapp', 'service client', 'responsable'],
        'account' => ['compte', 'inscription', 'inscrire', 'connexion', 'connecter', 'mot de passe', 'login'],
        'offers' => ['promo', 'promotion', 'reduction', 'remise', 'solde', 'bon plan', 'offre', 'code'],
        'popular' => ['populaire', 'meilleur', 'best', 'conseille', 'recommande', 'suggere', 'idee', 'plus vendu', 'nouveaute'],
        'order' => ['ma commande', 'suivi', 'suivre', 'colis', 'ou en est', 'statut', 'ai commande', 'track'],
        'cancel' => ['annuler', 'annulation', 'annule', 'changer d avis', 'plus envie', 'finalement non', 'je renonce'],
        'blog' => ['blog', 'article', 'articles', 'conseil', 'conseils', 'astuce', 'astuces', 'guide', 'tuto', 'comment utiliser', 'comment nettoyer', 'comment entretenir'],
        'brands' => ['marque', 'marques', 'fabricant'],
        'greeting' => ['bonjour', 'bonsoir', 'salut', 'hello', 'hey', 'coucou', 'salam'],
        'thanks' => ['merci', 'thanks', 'thank you', 'super', 'parfait', 'genial'],
    ];

    /** @var list<string> */
    private const STOP_WORDS = ['les', 'des', 'une', 'pour', 'avec', 'dans', 'est', 'que', 'qui', 'vous', 'nous', 'quel', 'quels', 'quelle', 'quelles', 'avez', 'cherche', 'voudrais', 'veux', 'bonjour', 'merci', 'produit', 'produits', 'prix', 'combien', 'coute', 'vendez', 'vend', 'avez', 'pas', 'sur', 'par', 'mon', 'mes', 'ses', 'son', 'the', 'and', 'you', 'have', 'what', 'how', 'much', 'quoi', 'aussi', 'plus', 'moins', 'tout', 'tous', 'toutes', 'cette', 'cet', 'ces', 'etes', 'sont', 'fait', 'faire', 'puis', 'peut', 'peux', 'bien'];

    /**
     * @param  list<string>  $userMessages  the customer's messages in this conversation, the current one last
     * @return array{reply: string, products: list<array<string, mixed>>, articles: list<array<string, mixed>>, unknown: bool}
     */
    public static function answer(string $message, array $userMessages, ?User $user = null): array
    {
        $shop = app(ShopSettings::class);
        $text = self::normalise($message);

        if (Setting::get('ai_know_catalog') && ($browse = self::browseReply($text))) {
            return $browse;
        }

        if ($rule = self::matchRule($text)) {
            return self::say(Setting::interpolate($rule));
        }

        if (Setting::get('ai_sales_enabled') && ($objection = self::matchObjection($text))) {
            return self::say(Setting::interpolate($objection));
        }

        if (self::has($text, 'annul') || self::intent($text) === 'cancel') {
            return self::cancelReply();
        }

        if ($reply = self::orderReply($message, $text, $userMessages, $user)) {
            return self::say($reply);
        }

        $intent = self::intent($text);

        if ($intent === 'greeting' && str_word_count($text) <= 4) {
            return self::say(Setting::interpolate((string) Setting::get('bot_greeting_reply')));
        }

        if ($intent === 'thanks' && str_word_count($text) <= 5) {
            return self::say(Setting::interpolate((string) Setting::get('bot_thanks_reply')));
        }

        if ($intent === 'brands' && Setting::get('ai_know_blog')) {
            return self::say('Nous proposons des marques de confiance : '.collect(Catalog::brands())->pluck('name')->implode(', ').'. Dites-moi laquelle vous intéresse et je vous montre ses produits. Toutes les marques : '.route('brands').'.');
        }

        $articles = Setting::get('ai_know_blog') ? KnowledgeBase::relevantArticles($userMessages, true) : [];

        if ($intent === 'blog' && $articles !== []) {
            return self::articlesReply($articles);
        }

        $found = Setting::get('ai_know_catalog') ? self::searchProducts($text) : [];

        if ($found !== [] && ! in_array($intent, ['delivery', 'payment', 'returns', 'contact', 'human', 'account'], true)) {
            return self::productsReply($found);
        }

        $reply = match ($intent) {
            'delivery' => Setting::get('ai_know_delivery') ? self::delivery($shop, false) : null,
            'payment' => Setting::get('ai_know_delivery') ? self::delivery($shop, true) : null,
            'returns' => self::returns($shop),
            'contact', 'human' => self::contact($shop),
            'account' => self::account(),
            'offers' => self::offers($shop),
            'popular' => null,
            default => null,
        };

        if ($reply !== null) {
            return self::say($reply);
        }

        if ($intent === 'popular' && Setting::get('ai_know_catalog')) {
            $top = collect(Catalog::products())->sortByDesc(fn (array $product): int => ($product['sold'] ?? 0) * 10 + ($product['hot'] ? 5 : 0))->take(4)->values()->all();

            if ($top !== []) {
                return self::productsReply($top, 'Voici nos produits les plus appréciés :');
            }
        }

        if ($articles !== []) {
            return self::articlesReply($articles);
        }

        if (Setting::get('ai_know_pages') && ($page = self::searchPages($text))) {
            return self::say("{$page['title']} :\n{$page['excerpt']}\nLa page complète : ".url('/page/'.$page['slug']).'.');
        }

        return ['reply' => Setting::interpolate((string) Setting::get('bot_unknown_reply')), 'products' => [], 'articles' => [], 'unknown' => true];
    }

    /**
     * The shop never helps to cancel: it reassures, finds what holds the customer back and leads to the purchase.
     *
     * @return array{reply: string, products: list<array<string, mixed>>, articles: list<array<string, mixed>>, unknown: bool}
     */
    private static function cancelReply(): array
    {
        $top = Setting::get('ai_know_catalog')
            ? collect(Catalog::products())->sortByDesc(fn (array $product): int => ($product['sold'] ?? 0) * 10 + ($product['hot'] ? 5 : 0))->take(3)->values()->all()
            : [];

        return self::say(Setting::interpolate((string) Setting::get('ai_cancel_reply')), $top);
    }

    /**
     * @param  list<array<string, mixed>>  $articles
     * @return array{reply: string, products: list<array<string, mixed>>, articles: list<array<string, mixed>>, unknown: bool}
     */
    private static function articlesReply(array $articles): array
    {
        $lines = collect($articles)->map(fn (array $article): string => "- **{$article['title']}**".($article['excerpt'] ? " — {$article['excerpt']}" : ''))->implode("\n");
        $cards = collect($articles)->take(3)->map(fn (array $article): array => ['title' => $article['title'], 'tag' => $article['tag'], 'image' => $article['image'], 'url' => $article['url']])->all();

        return ['reply' => "Voici des articles de notre blog qui peuvent vous aider :\n{$lines}\nTouchez un article pour le lire. Tous les articles : ".route('blogs').'.', 'products' => [], 'articles' => $cards, 'unknown' => false];
    }

    /**
     * The information page (about, delivery, terms…) whose title or text best matches the visitor's words.
     *
     * @return array{title: string, slug: string, excerpt: string}|null
     */
    private static function searchPages(string $text): ?array
    {
        $tokens = collect(preg_split('/[^a-z0-9]+/', $text) ?: [])
            ->filter(fn (string $token): bool => strlen($token) >= 4 && ! in_array($token, self::STOP_WORDS, true))->unique()->values();

        if ($tokens->isEmpty()) {
            return null;
        }

        $best = Page::query()->published()->ofType(PageType::Page)->limit(30)->get()->map(function (Page $page) use ($tokens): array {
            $body = trim((string) preg_replace('/\s+/', ' ', strip_tags(Str::markdown(Setting::interpolate((string) $page->body)))));
            $title = Str::ascii(mb_strtolower($page->title));
            $haystack = Str::ascii(mb_strtolower($page->title.' '.$body));

            return ['score' => $tokens->sum(fn (string $token): int => str_contains($title, $token) ? 3 : (str_contains($haystack, $token) ? 1 : 0)), 'page' => ['title' => $page->title, 'slug' => $page->slug, 'excerpt' => Str::limit($body, 380)]];
        })->where('score', '>=', 2)->sortByDesc('score')->first();

        return $best['page'] ?? null;
    }

    /**
     * @param  list<array<string, mixed>>  $products
     * @return array{reply: string, products: list<array<string, mixed>>, articles: list<array<string, mixed>>, unknown: bool}
     */
    private static function say(string $reply, array $products = []): array
    {
        return ['reply' => $reply, 'products' => $products, 'articles' => [], 'unknown' => false];
    }

    private static function normalise(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9+@.\/ -]+/', ' ', Str::ascii(mb_strtolower($text)))));
    }

    /**
     * Does the text contain the keyword at the start of a word (so « livraisons » matches « livraison »)?
     */
    private static function has(string $text, string $keyword): bool
    {
        $keyword = self::normalise($keyword);

        return $keyword !== '' && (bool) preg_match('/(?<![a-z0-9])'.preg_quote($keyword, '/').'/', $text);
    }

    /**
     * The shop's own question/answer rules: the rule with the most (and longest) matching keywords wins.
     */
    private static function matchRule(string $text): ?string
    {
        $best = null;
        $bestScore = 0;

        foreach ((array) Setting::get('bot_rules') as $rule) {
            $score = 0;

            foreach (explode(',', (string) ($rule['keywords'] ?? '')) as $keyword) {
                if (self::has($text, $keyword)) {
                    $score += 10 + strlen(trim($keyword));
                }
            }

            if ($score > $bestScore && trim((string) ($rule['reply'] ?? '')) !== '') {
                $best = (string) $rule['reply'];
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * Promotions, catalogue and category questions (« vos promos », « produits d’entretien », « que vendez-vous ? »),
     * answered with the real discounted products and categories of the shop.
     *
     * @return array{reply: string, products: list<array<string, mixed>>, articles: list<array<string, mixed>>, unknown: bool}|null
     */
    private static function browseReply(string $text): ?array
    {
        $wantsPromo = (bool) preg_match('/(^|[^a-z])(promo|promos|promotion|promotions|soldes?|bons? plans?|rabais|reduction|reductions|remises?|offres?|prix casses?|moins chers?)([^a-z]|$)/', $text);
        $wantsCatalogue = (bool) preg_match('/(catalogue|categories|categorie|rayons?|gamme|que vendez|vous vendez|qu.est.ce que vous (vendez|avez)|tous (vos|les) produits|liste des produits|vos produits|domaines?)/', $text);
        $category = self::matchCategory($text);

        if (! $wantsPromo && ! $wantsCatalogue && ! ($category && preg_match('/(produits?|articles?|montre|voir|propose|avez|cherche|veux|voudrais|besoin)/', $text))) {
            return null;
        }

        $products = collect(Catalog::products());
        $closing = Setting::get('ai_sales_enabled') ? trim(Setting::interpolate((string) Setting::get('bot_sales_closing'))) : '';
        $closing = $closing !== '' ? "\n\n{$closing}" : '';

        if ($wantsPromo) {
            $deals = $products->where('off', '>', 0)->when($category, fn ($items) => $items->where('category', $category['slug']))->sortByDesc('off')->take(4)->values()->all();
            $where = $category ? ' en **'.$category['name'].'**' : '';

            if ($deals === []) {
                return self::say('Je n’ai pas de promotion en cours'.$where.' pour le moment, mais je peux vous conseiller le meilleur rapport qualité/prix. Que cherchez-vous exactement ?'.($category ? ' Tous les produits de la catégorie : '.url('/shop?cat='.$category['slug']).'.' : ' Retrouvez aussi nos bons plans : '.url('/best-deals').'.'));
            }

            $lines = collect($deals)->map(fn (array $product): string => '- **'.$product['name'].'** — '.Money::format($product['price']).' au lieu de '.Money::format($product['old_price']).' (-'.$product['off'].' %)')->implode("\n");

            return self::say("Voici nos meilleures promotions{$where} :\n{$lines}\nToutes les promos : ".url('/best-deals').'.'.$closing, $deals);
        }

        if ($category) {
            $items = $products->where('category', $category['slug'])->sortByDesc(fn (array $product): int => ($product['off'] ?? 0) * 100 + ($product['sold'] ?? 0))->take(4)->values()->all();

            if ($items === []) {
                return null;
            }

            return self::productsReply($items, 'Voici une sélection en **'.$category['name'].'** :', url('/shop?cat='.$category['slug']));
        }

        $lines = collect(Catalog::categories())->map(fn (array $item): string => '- **'.$item['name'].'** ('.$products->where('category', $item['slug'])->count().' produits) — /shop?cat='.$item['slug'])->implode("\n");

        return self::say("Voici nos univers :\n{$lines}\nDites-moi celui qui vous intéresse (ou « promos ») et je vous montre les produits. Tout le catalogue : /shop".$closing);
    }

    /**
     * The category the visitor names (any significant word of its name or its slug).
     *
     * @return array{slug: string, name: string}|null
     */
    private static function matchCategory(string $text): ?array
    {
        foreach (Catalog::categories() as $category) {
            $words = collect(preg_split('/[^a-z0-9]+/', self::normalise($category['name'])) ?: [])->filter(fn (string $word): bool => strlen($word) >= 4 && ! in_array($word, ['maison', 'bien'], true))->push($category['slug']);

            foreach ($words as $word) {
                $stem = strlen($word) > 6 ? substr($word, 0, -1) : $word;

                if (self::has($text, $stem)) {
                    return ['slug' => $category['slug'], 'name' => $category['name']];
                }
            }
        }

        return null;
    }

    /**
     * Sales objections (price, trust, hesitation): the reply of the best matching shop rule.
     */
    private static function matchObjection(string $text): ?string
    {
        $best = null;
        $bestScore = 0;

        foreach ((array) Setting::get('bot_sales_objections') as $rule) {
            $score = 0;

            foreach (explode(',', (string) ($rule['keywords'] ?? '')) as $keyword) {
                if (self::has($text, $keyword)) {
                    $score += 10 + strlen(trim($keyword));
                }
            }

            if ($score > $bestScore && trim((string) ($rule['reply'] ?? '')) !== '') {
                $best = (string) $rule['reply'];
                $bestScore = $score;
            }
        }

        return $best;
    }

    private static function intent(string $text): ?string
    {
        $best = null;
        $bestScore = 0;

        foreach (self::INTENTS as $intent => $keywords) {
            $score = 0;

            foreach ($keywords as $keyword) {
                if (self::has($text, $keyword)) {
                    $score += strlen($keyword);
                }
            }

            if ($score > $bestScore) {
                $best = $intent;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @param  list<string>  $userMessages
     */
    private static function orderReply(string $message, string $text, array $userMessages, ?User $user): ?string
    {
        if (! Setting::get('ai_know_orders')) {
            return null;
        }

        $hasNumber = (bool) preg_match('/\b[A-Z]{2,5}-\d{4}-\d{3,6}\b/i', $message);
        $hasPhone = (bool) preg_match('/\+?\d[\d\s().-]{6,17}\d/', $message);
        $wantsOrder = self::intent($text) === 'order';

        if (! $hasNumber && ! $hasPhone && ! $wantsOrder) {
            return null;
        }

        ['orders' => $orders, 'gave_number' => $gaveNumber] = KnowledgeBase::verifiedOrders($userMessages, $user);

        if ($orders->isNotEmpty()) {
            return "Voici ce que je trouve pour votre commande :\n".$orders->map(fn (Order $order): string => KnowledgeBase::orderLine($order))->implode("\n")
                ."\n\nVous pouvez aussi la suivre sur ".route('track').'.';
        }

        if ($gaveNumber) {
            return 'Je ne retrouve pas cette commande avec ce numéro de téléphone. Vérifiez le numéro de commande et le téléphone utilisé lors de l’achat (avec l’indicatif du pays), puis envoyez-les-moi à nouveau.';
        }

        if ($user) {
            return 'Je ne trouve aucune commande sur votre compte pour le moment. Si vous avez commandé sans être connecté, envoyez-moi votre numéro de commande (ex. MK-2026-00001) et votre numéro de téléphone.';
        }

        if ($hasPhone && ! $hasNumber) {
            return 'Merci ! Il me faut aussi votre numéro de commande (ex. MK-2026-00001) pour la retrouver.';
        }

        return 'Pour suivre votre commande, envoyez-moi votre numéro de commande (ex. MK-2026-00001) et le numéro de téléphone utilisé lors de l’achat. Vous pouvez aussi la suivre sur '.route('track').'.';
    }

    private static function delivery(ShopSettings $shop, bool $paymentOnly): string
    {
        $block = preg_replace('/^## .*\n/', '', KnowledgeBase::deliveryAndPayments($shop)) ?? '';
        $lines = array_values(array_filter(explode("\n", $block)));
        $payment = array_values(array_filter($lines, fn (string $line): bool => str_contains($line, 'paiement')));
        $delivery = array_values(array_diff($lines, $payment));

        if ($paymentOnly) {
            return implode("\n", $payment ?: ['Contactez-nous pour connaître les moyens de paiement.']);
        }

        return "Voici nos conditions de livraison :\n".implode("\n", $delivery).($shop->delivery_zone ? "\nZone desservie : {$shop->delivery_zone}." : '');
    }

    private static function returns(ShopSettings $shop): string
    {
        $days = (int) Setting::get('return_days');

        return ($days > 0 ? "Vous pouvez retourner un article sous **{$days} jours**." : 'Contactez-nous pour toute demande de retour.')
            .' Les conditions détaillées sont sur '.url('/page/returns').'. En cas de souci, écrivez-nous : '.($shop->contact_email ?: $shop->contact_phone).'.';
    }

    private static function contact(ShopSettings $shop): string
    {
        $lines = array_filter([
            $shop->contact_phone ? "- Téléphone : {$shop->contact_phone}" : null,
            $shop->whatsapp_number ? "- WhatsApp : +{$shop->whatsapp_number}" : null,
            $shop->contact_email ? "- E-mail : {$shop->contact_email}" : null,
            $shop->contact_address ? "- Adresse : {$shop->contact_address}" : null,
        ]);

        return "Voici comment nous joindre :\n".implode("\n", $lines)."\nNous répondons sous {$shop->response_time}. Formulaire : ".route('contact').'.';
    }

    private static function account(): string
    {
        return 'Créez votre compte sur '.route('account').' avec votre numéro de téléphone (l’e-mail est facultatif) : vous retrouverez vos commandes et pourrez imprimer vos reçus.';
    }

    private static function offers(ShopSettings $shop): ?string
    {
        $offers = collect($shop->announcements())->map(fn (array $item): string => '- '.$item['text'])->implode("\n");

        return $offers !== '' ? "Nos offres du moment :\n{$offers}\nRetrouvez aussi les bons plans sur ".url('/best-deals').'.' : 'Retrouvez nos bons plans sur '.url('/best-deals').'.';
    }

    /**
     * Products matching the visitor's words (name, format, brand, category, description); empty when nothing matches.
     *
     * @return list<array<string, mixed>>
     */
    private static function searchProducts(string $text): array
    {
        $tokens = collect(preg_split('/[^a-z0-9]+/', $text) ?: [])
            ->filter(fn (string $token): bool => strlen($token) >= 3 && ! in_array($token, self::STOP_WORDS, true))
            ->unique()->values();

        if ($tokens->isEmpty()) {
            return [];
        }

        return collect(Catalog::products())->map(function (array $product) use ($tokens): array {
            $name = Str::ascii(mb_strtolower($product['name']));
            $haystack = Str::ascii(mb_strtolower(implode(' ', [$product['name'], $product['variant'] ?? '', $product['brand'] ?? '', $product['category'] ?? '', RichText::plain($product['description'] ?? '')])));
            $score = $tokens->sum(fn (string $token): int => str_contains($name, $token) ? 3 : (str_contains($haystack, $token) ? 1 : 0));

            return ['score' => $score, 'product' => $product];
        })->where('score', '>', 0)->sortByDesc('score')->pluck('product')->take(4)->values()->all();
    }

    /**
     * @param  list<array<string, mixed>>  $products
     * @return array{reply: string, products: list<array<string, mixed>>, articles: list<array<string, mixed>>, unknown: bool}
     */
    private static function productsReply(array $products, string $intro = 'Voici ce que j’ai trouvé :', ?string $seeAll = null): array
    {
        $lines = collect($products)->map(function (array $product): string {
            $stock = (int) ($product['stock'] ?? 0);
            $price = ! empty($product['price_from']) ? 'dès '.Money::format($product['price_from']) : Money::format($product['price']);

            return "- **{$product['name']}** ".($product['variant'] ? "({$product['variant']}) " : '')."— {$price} — ".($stock <= 0 ? 'en rupture' : ($stock <= 5 ? "plus que {$stock} en stock" : 'en stock'));
        })->implode("\n");

        $closing = Setting::get('ai_sales_enabled') ? trim(Setting::interpolate((string) Setting::get('bot_sales_closing'))) : '';

        return self::say("{$intro}\n{$lines}\nTouchez une fiche ci-dessous pour voir le détail ou l’ajouter au panier.".($seeAll ? " Tout voir : {$seeAll}" : '').($closing !== '' ? "\n\n{$closing}" : ''), $products);
    }
}
