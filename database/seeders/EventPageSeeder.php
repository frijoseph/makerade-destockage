<?php

namespace Database\Seeders;

use App\Models\EventPage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Crée (ou met à jour) la page d'offres de démonstration « Black Friday (test) »
 * et copie ses photos de paniers dans le stockage public.
 */
class EventPageSeeder extends Seeder
{
    public function run(): void
    {
        $source = database_path('seeders/assets/events');
        Storage::disk('public')->makeDirectory('events');

        foreach (File::files($source) as $file) {
            Storage::disk('public')->put('events/'.$file->getFilename(), File::get($file->getPathname()));
        }

        $offers = [
            ['bf1', 'Pack Lessive complète', 'Lessive, assouplissant et parfum de linge.', 'Meilleure vente', 19900, [['ariel-lessive-pods-extra-clean-power', 1], ['soupline-assouplissant-recharge-lavande-a-diluer', 1], ['lenor-parfum-de-linge-en-perles-vanille-et-fleur-de-mimosa', 1]]],
            ['bf2', 'Pack Cuisine impeccable', 'Vaisselle et four, tout est net.', '', 17500, [['sun-tout-en-1-citron-bergamote', 1], ['sun-optimum-ultra-degraissant-fleur-doranger-et-eucalyptus', 1], ['decap-four-express-mousse-active', 1]]],
            ['bf3', '3 Ambi Pur pour le prix de 2', 'Une maison qui sent bon.', '3 pour 2', 4000, [['ambi-pur-odor-stop-tea-tree-et-pine', 3]]],
            ['bf4', 'Pack Maison saine', 'Désinfectants Sanytol pour toute la maison.', '', 6900, [['sanytol-desinfectant-degraissant', 1], ['sanytol-multi-usages-eucalyptus', 1], ['sanytol-gel-lavant-aloe-vera-et-the-vert', 1]]],
            ['bf5', 'Pack Douceur corps', 'Lait hydratant, lait réparateur et gel douche.', '', 9500, [['le-petit-marseillais-lait-corps-reparation-peaux-abimees', 1], ['le-petit-marseillais-lait-corps-hydratant-nutrition', 1], ['le-petit-marseillais-gel-douche-lait-de-vanille-bio', 1]]],
            ['bf6', 'Offre unique : Skip Ultra', 'Le concentré pour linge sensible, à prix choc.', 'Prix choc', 8900, [['skip-ultra-concentre-ultimate-sensible', 1]]],
        ];

        EventPage::query()->updateOrCreate(['slug' => 'black-friday-test'], [
            'name' => 'Black Friday (test)',
            'title' => 'Black Friday : des packs à prix cassés',
            'subtitle' => 'Lessive, cuisine, maison, soins : composez votre routine et économisez.',
            'intro' => 'Page de test : les offres s’appliquent automatiquement dans le panier tant que tous les produits du pack y sont.',
            'badge' => 'Offre limitée',
            'countdown_label' => 'L’offre se termine dans',
            'bg_color' => '#8b5a2b',
            'text_color' => '#fff7e6',
            'accent_color' => '#f5b82e',
            'ribbon_color' => '#c8202f',
            'pattern' => 'wicker',
            'effect' => 'pulse',
            'is_active' => true,
            'show_in_menu' => true,
            'position' => 0,
            'starts_at' => now()->startOfWeek()->setTime(8, 0),
            'ends_at' => now()->startOfWeek()->addDays(5)->setTime(23, 59),
            'offers' => array_map(fn (array $o) => [
                'id' => $o[0], 'title' => $o[1], 'text' => $o[2], 'badge' => $o[3],
                'image' => 'events/panier-'.$o[0].'.webp', 'offer_price' => $o[4], 'old_price' => null, 'is_active' => true,
                'items' => array_map(fn (array $i) => ['slug' => $i[0], 'qty' => $i[1]], $o[5]),
            ], $offers),
        ]);
    }
}
