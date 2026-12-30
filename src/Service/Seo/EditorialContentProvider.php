<?php

declare(strict_types=1);

namespace App\Service\Seo;

use App\Entity\Ingredient;
use App\Enum\DietTag;
use App\Enum\IngredientAisle;

/**
 * Contenus éditoriaux structurés pour le référencement naturel (SEO) et le maillage interne :
 * - Guides pratiques & anti-gaspi (/guides, /guides/{slug})
 * - Dossiers régimes & nutrition strictement publics (/regimes, /regimes/{slug}) — JAMAIS Halal ni Casher
 * - Fiches conseils par ingrédient & rayon (/ingredients, /ingredients/{slug})
 * - Schémas JSON-LD BreadcrumbList, FAQPage et Article.
 */
final readonly class EditorialContentProvider
{
    public const LIGHT_DIET_SLUG = 'recettes-legeres';
    public const PORK_FREE_DIET_SLUG = 'sans-porc';

    /**
     * Dossiers régimes & pré-filtres alimentaires (/regimes et /regimes/{slug}) :
     * - les 5 DietTag::publicCases() (vegan, sans-gluten, sans-lactose, sans-legumineuses, sans-champignons)
     * - sans-porc (pré-filtre sans porc & sans alcool / halal, sans jamais afficher de badge Halal sur les cartes recettes)
     * - recettes-legeres (isWeightLoss === true).
     *
     * @return array<string, array{
     *     slug: string,
     *     label: string,
     *     title: string,
     *     kicker: string,
     *     emoji: string,
     *     metaDescription: string,
     *     lead: string,
     *     dietTag: DietTag|null,
     *     weightLoss: bool,
     *     allowHalalPreFilter?: bool,
     *     principles: list<string>,
     *     tips: list<string>,
     *     stapleSearchTerms: list<string>,
     *     relatedGuideSlugs: list<string>,
     *     faq: list<array{question: string, answer: string}>
     * }>
     */
    public function publicDietHubs(): array
    {
        return [
            'vegan' => [
                'slug' => 'vegan',
                'label' => 'Vegan',
                'title' => 'Recettes vegan gourmandes & équilibrées au quotidien',
                'kicker' => 'Cuisine 100 % végétale',
                'emoji' => '🌱',
                'metaDescription' => 'Découvrez nos recettes vegan faciles, généreuses et riches en saveurs : protéines végétales, légumes rôtis, desserts sans œufs ni produits laitiers.',
                'lead' => 'Cuisiner 100 % végétal sans renoncer au fondant ni à la gourmandise : associez céréales, légumineuses, oléagineux et épices douces avec ce que vous avez déjà au placard.',
                'dietTag' => DietTag::VEGAN,
                'weightLoss' => false,
                'principles' => [
                    'Marier une céréale (riz, blé, flocons d’avoine) et une source protéique végétale pour des assiettes rassasiantes.',
                    'Miser sur les corps gras aromatiques (huile d’olive, purée de sésame, lait de coco) pour apporter rondeur et onctuosité.',
                    'Relever chaque plat en fin de cuisson avec des herbes fraîches, un trait de jus de citron ou des graines torréfiées.',
                ],
                'tips' => [
                    'En pâtisserie, une compote de pommes ou une banane bien mûre remplace facilement un œuf pour lier un gâteau moelleux.',
                    'Un filet de crème végétale ou de lait de coco adoucit instantanément un velouté de légumes ou un curry maison.',
                ],
                'stapleSearchTerms' => ['pois-chiches', 'lentilles', 'lait-de-coco', 'citron', 'huile-d-olive', 'riz'],
                'relatedGuideSlugs' => ['substitutions-en-cuisine', 'cuisine-anti-gaspi-frigo'],
                'faq' => [
                    [
                        'question' => 'Comment réussir une recette vegan rassasiante pour le dîner ?',
                        'answer' => 'Combinez des légumes de saison rôtis ou mijotés avec une base riche en fibres et protéines végétales (lentilles, pois chiches, tofu, riz complet) et une sauce parfumée.',
                    ],
                    [
                        'question' => 'Par quoi remplacer le beurre et les œufs dans un dessert vegan ?',
                        'answer' => 'L’huile neutre, l’huile d’olive douce ou la margarine végétale remplacent le beurre, tandis que la compote de fruits, la fécule ou le lait végétal assurent le moelleux.',
                    ],
                    [
                        'question' => 'Comment Kookly identifie-t-il les recettes vegan ?',
                        'answer' => 'Chaque ingrédient de la recette est vérifié automatiquement : seules les fiches dont 100 % des ingrédients sont compatibles avec une alimentation végétale reçoivent le badge Vegan.',
                    ],
                ],
            ],
            'sans-gluten' => [
                'slug' => 'sans-gluten',
                'label' => 'Sans gluten',
                'title' => 'Recettes sans gluten faciles, savoureuses et faites maison',
                'kicker' => 'Cuisine sans blé ni gluten',
                'emoji' => '🌾',
                'metaDescription' => 'Idées de repas, plats familiaux et desserts sans gluten : cuisinez naturellement avec le riz, le sarrasin, la pomme de terre, le maïs et les légumes frais.',
                'lead' => 'Pas besoin d’ingrédients introuvables pour régaler toute la tablée sans gluten : privilégiez les produits bruts naturellement exempts de blé et les farines alternatives pleines de caractère.',
                'dietTag' => DietTag::GLUTEN_FREE,
                'weightLoss' => false,
                'principles' => [
                    'S’appuyer sur des bases naturellement sans gluten : riz parfumé, pommes de terre grenaille, quinoa, polenta ou sarrasin.',
                    'Épaissir les sauces et veloutés avec de la fécule de maïs ou de pomme de terre plutôt qu’avec un roux de farine de blé.',
                    'Associer deux farines complémentaires (riz + poudre d’amande ou maïs) en pâtisserie pour éviter les textures friables.',
                ],
                'tips' => [
                    'Délayez toujours la fécule dans un peu de liquide froid avant de l’incorporer à une sauce chaude pour éviter tout grumeau.',
                    'La poudre d’amande ou de noisette apporte un moelleux incomparable aux gâteaux et fondants au chocolat sans farine.',
                ],
                'stapleSearchTerms' => ['riz', 'pomme-de-terre', 'oeuf', 'chocolat', 'citron', 'carotte'],
                'relatedGuideSlugs' => ['substitutions-en-cuisine', 'liste-de-courses-par-rayon'],
                'faq' => [
                    [
                        'question' => 'Quels féculents privilégier au quotidien dans un menu sans gluten ?',
                        'answer' => 'Le riz (basmati, rond, complet), la pomme de terre, la patate douce, le quinoa, le sarrasin, le maïs et toutes les légumineuses sont naturellement dépourvus de gluten.',
                    ],
                    [
                        'question' => 'Comment lier une quiche ou un gâteau sans farine de blé ?',
                        'answer' => 'Un mélange de fécule de maïs et de poudre d’amande, ou de farine de riz demi-complet, offre une tenue souple et dorée à la cuisson.',
                    ],
                    [
                        'question' => 'Puis-je combiner le filtre Sans gluten avec d’autres préférences ?',
                        'answer' => 'Oui : sur le catalogue Kookly ou dans votre espace membre, vous pouvez croiser Sans gluten avec Sans lactose, Vegan ou vos ingrédients du frigo.',
                    ],
                ],
            ],
            'sans-lactose' => [
                'slug' => 'sans-lactose',
                'label' => 'Sans lactose',
                'title' => 'Recettes sans lactose digestes, crémeuses et gourmandes',
                'kicker' => 'Confort digestif & gourmandise',
                'emoji' => '🥥',
                'metaDescription' => 'Plats mijotés, entrées fraîches et desserts sans lactose : toutes nos recettes sans lait, crème ni fromage pour cuisiner léger et savoureux.',
                'lead' => 'Cuisiner sans produits laitiers ouvre la porte à des textures veloutées et parfumées grâce à l’huile d’olive, aux boissons végétales, au lait de coco et aux bouillons maison.',
                'dietTag' => DietTag::LACTOSE_FREE,
                'weightLoss' => false,
                'principles' => [
                    'Remplacer la crème laitière par du lait de coco, une crème d’avoine/soja cuisine ou un velouté de légumes mixé.',
                    'Cuire viandes, poissons et légumes à l’huile d’olive vierge extra pour une saveur méditerranéenne franche.',
                    'Miser sur les émulsions à l’œuf, à la moutarde ou aux purées d’oléagineux pour obtenir des sauces nappantes.',
                ],
                'tips' => [
                    'Dans une purée maison, un filet d’huile d’olive fruitée et une louche d’eau de cuisson remplacent merveilleusement le duo beurre-lait.',
                    'Pour les crêpes et gâteaux, le lait d’amande ou d’avoine s’utilise exactement dans les mêmes proportions (1 pour 1).',
                ],
                'stapleSearchTerms' => ['huile-d-olive', 'lait-de-coco', 'oeuf', 'tomate', 'ail', 'pomme'],
                'relatedGuideSlugs' => ['substitutions-en-cuisine', 'planifier-repas-semaine'],
                'faq' => [
                    [
                        'question' => 'Les œufs contiennent-ils du lactose ?',
                        'answer' => 'Non, les œufs ne sont pas des produits laitiers et ne contiennent aucun lactose : ils sont précieux en cuisine sans lactose pour lier crèmes, quiches et pâtisseries.',
                    ],
                    [
                        'question' => 'Quel ingrédient apporte du crémeux sans crème fraîche ?',
                        'answer' => 'Le lait de coco dans les currys et soupes, une pomme de terre mixée dans un potage, ou une boisson végétale dans les appareils sucrés apportent un fondant parfait.',
                    ],
                    [
                        'question' => 'Comment planifier une semaine complète sans lactose ?',
                        'answer' => 'Activez le filtre Sans lactose dans vos préférences Kookly : votre frigo, votre semainier et votre liste de courses n’afficheront que des recettes compatibles.',
                    ],
                ],
            ],
            self::PORK_FREE_DIET_SLUG => [
                'slug' => self::PORK_FREE_DIET_SLUG,
                'label' => 'Sans porc (Halal)',
                'title' => 'Recettes sans porc (halal) : plats familiaux, mijotés & idées du quotidien',
                'kicker' => 'Pré-filtre sans porc ni alcool',
                'emoji' => '🍲',
                'metaDescription' => 'Découvrez notre sélection pré-filtrée de recettes sans porc ni alcool (compatibles halal) : volailles rôties, poissons, plats végétariens, entrées et desserts maison.',
                'lead' => 'Retrouvez en un clic toutes les recettes du catalogue garanties sans porc (ni charcuterie porcine, ni gélatine porcine) et sans alcool de cuisson : volailles parfumées, poissons, tajines de légumes, pâtes généreuses et pâtisseries.',
                'dietTag' => DietTag::HALAL,
                'weightLoss' => false,
                'allowHalalPreFilter' => true,
                'principles' => [
                    'Écarter automatiquement tout ingrédient porcin (lardons, jambon, saucisse, gélatine) ainsi que tout alcool ou vin de déglaçage.',
                    'Miser sur les marinades d’épices douces, le citron confit, l’ail rôti, les herbes fraîches et les bouillons de volaille ou de légumes.',
                    'Varier les protéines entre volailles tendres, bœuf mijoté, poissons au four, œufs et légumineuses riches en goût.',
                ],
                'tips' => [
                    'Pour remplacer des lardons fumés dans une quiche ou des pâtes, faites dorer des dés de blanc de dinde fumée ou des oignons caramélisés au paprika fumé.',
                    'Pour déglacer une poêle sans vin blanc, un trait de bouillon chaud additionné d’un filet de jus de citron décolle parfaitement tous les sucs.',
                ],
                'stapleSearchTerms' => ['poulet', 'oeuf', 'riz', 'pois-chiches', 'tomate', 'citron'],
                'relatedGuideSlugs' => ['substitutions-en-cuisine', 'planifier-repas-semaine'],
                'faq' => [
                    [
                        'question' => 'Comment sont filtrées les recettes de cette sélection sans porc (halal) ?',
                        'answer' => 'Le moteur Kookly vérifie chaque ingrédient de la recette et exclut automatiquement toute fiche contenant du porc ou de l’alcool.',
                    ],
                    [
                        'question' => 'Par quoi remplacer le vin de cuisson dans un plat mijoté ?',
                        'answer' => 'Un bouillon de légumes ou de volaille relevé d’une pointe de vinaigre de cidre, de jus de citron ou de concentré de tomate apporte la même rondeur acidulée.',
                    ],
                    [
                        'question' => 'Puis-je activer ce filtre par défaut sur tout mon compte ?',
                        'answer' => 'Oui : dans vos préférences membre, cochez ce filtre privé une seule fois pour que votre frigo, votre semainier et vos suggestions l’appliquent automatiquement.',
                    ],
                ],
            ],
            'sans-legumineuses' => [
                'slug' => 'sans-legumineuses',
                'label' => 'Sans légumineuses',
                'title' => 'Recettes sans légumineuses variées et faciles à digérer',
                'kicker' => 'Digestion douce au quotidien',
                'emoji' => '🥕',
                'metaDescription' => 'Retrouvez nos recettes garanties sans légumineuses (sans lentilles, pois chiches, haricots secs ni soja) pour des menus doux et équilibrés.',
                'lead' => 'Que vous limitiez les FODMAP ou souhaitiez simplement ménager votre digestion, composez des repas complets autour des légumes tendres, des céréales douces, des œufs, du poisson ou des volailles.',
                'dietTag' => DietTag::LEGUME_FREE,
                'weightLoss' => false,
                'principles' => [
                    'Varier les légumes racines et courges rôties (carotte, courgette, patate douce) plus doux pour le système digestif.',
                    'Privilégier des accompagnements digestes comme le riz basmati, la pomme de terre vapeur ou la semoule fine.',
                    'Apporter les protéines via les œufs, le poisson, la volaille ou les graines et fruits à coque selon vos habitudes.',
                ],
                'tips' => [
                    'La cuisson douce à l’étouffée ou au four concentre les arômes des légumes sans alourdir le repas.',
                    'Les herbes fraîches (persil, ciboulette, basilic) et le gingembre frais parfument les plats tout en facilitant la digestion.',
                ],
                'stapleSearchTerms' => ['courgette', 'carotte', 'riz', 'poulet', 'oeuf', 'citron'],
                'relatedGuideSlugs' => ['planifier-repas-semaine', 'cuisine-anti-gaspi-frigo'],
                'faq' => [
                    [
                        'question' => 'Quels aliments sont exclus par le filtre Sans légumineuses ?',
                        'answer' => 'Les lentilles, pois chiches, haricots rouges ou blancs, fèves, pois cassés et dérivés de légumes secs sont écartés automatiquement.',
                    ],
                    [
                        'question' => 'Comment garder des repas rassasiants sans légumes secs ?',
                        'answer' => 'Associez un féculent bien toléré (riz, pomme de terre, pâtes), une portion généreuse de légumes cuits et une source de protéines de qualité.',
                    ],
                    [
                        'question' => 'Peut-on cuisiner anti-gaspi sans légumineuses ?',
                        'answer' => 'Tout à fait : poêlées de légumes du frigo, frittatas, gratins, soupes veloutées et salades composées valorisent les produits frais sans aucun légume sec.',
                    ],
                ],
            ],
            'sans-champignons' => [
                'slug' => 'sans-champignons',
                'label' => 'Sans champignons',
                'title' => 'Recettes garanties sans champignons pour toute la famille',
                'kicker' => 'Plaisir à table sans tri dans l’assiette',
                'emoji' => '🍲',
                'metaDescription' => 'Parcourez toutes nos recettes garanties sans champignons : plats mijotés, pâtes, quiches et entrées gourmandes appréciées de toute la tablée.',
                'lead' => 'Allergie, intolérance aux tréhaloses ou simple aversion : cuisinez l’esprit tranquille avec une sélection de plats généreux où l’umami vient des légumes caramélisés, des herbes et des épices.',
                'dietTag' => DietTag::MUSHROOM_FREE,
                'weightLoss' => false,
                'principles' => [
                    'Développer la profondeur aromatique (umami) grâce aux oignons fondants, à la tomate rôtie, à l’ail doux ou au parmesan.',
                    'Apporter du fondant dans les mijotés et poêlées avec l’aubergine, la courgette dorée ou le poivron rôti.',
                    'Adapter facilement les grands classiques familiaux (blanquette, risotto, quiche, pâtes crémeuses) sans champignons.',
                ],
                'tips' => [
                    'Des dés d’aubergine ou de courgette saisis à feu vif remplacent avantageusement la texture charnue des champignons dans une sauce.',
                    'Vous pouvez aussi bannir un ingrédient précis dans vos préférences membre pour l’exclure de tout votre espace, même en Mode Invités.',
                ],
                'stapleSearchTerms' => ['tomate', 'oignon', 'courgette', 'ail', 'poulet', 'pates'],
                'relatedGuideSlugs' => ['cuisine-anti-gaspi-frigo', 'planifier-repas-semaine'],
                'faq' => [
                    [
                        'question' => 'Par quel légume remplacer les champignons dans un plat en sauce ?',
                        'answer' => 'Les carottes fondantes, les courgettes saisies, le fenouil braisé ou les dés d’aubergine dorés offrent du relief et absorbent très bien les sauces.',
                    ],
                    [
                        'question' => 'Comment donner du goût boisé ou corsé à un risotto sans champignons ?',
                        'answer' => 'Faites suer longuement échalotes et ail dans l’huile d’olive, utilisez un bon bouillon maison infusé au thym et terminez par un zeste de citron ou du fromage affiné.',
                    ],
                    [
                        'question' => 'Quelle différence entre ce filtre et les ingrédients bannis ?',
                        'answer' => 'Le filtre Sans champignons permet d’explorer librement le catalogue public, tandis que les ingrédients bannis de votre compte excluent définitivement toute recette concernée sur votre espace.',
                    ],
                ],
            ],
            self::LIGHT_DIET_SLUG => [
                'slug' => self::LIGHT_DIET_SLUG,
                'label' => 'Assiettes légères',
                'title' => 'Recettes légères & équilibrées pleines de goût',
                'kicker' => 'Objectif légèreté · Cuisine fraîche',
                'emoji' => '✨',
                'metaDescription' => 'Idées de repas légers et rassasiants avec calories par part calculées : entrées croquantes, plats équilibrés et desserts fruités faits maison.',
                'lead' => 'Manger plus léger ne veut jamais dire manger triste : jouez sur les cuissons vives, les marinades citronnées, les épices parfumées et la générosité des fruits et légumes frais.',
                'dietTag' => null,
                'weightLoss' => true,
                'principles' => [
                    'Composer la moitié de l’assiette avec des légumes colorés croquants ou rôtis au four avec très peu de matière grasse.',
                    'Miser sur les assaisonnements vifs : agrumes, vinaigres doux, moutarde, herbes fraîches et épices torréfiées.',
                    'Ajuster précisément les portions à votre tablée grâce au calculateur de parts et à l’affichage des calories par portion.',
                ],
                'tips' => [
                    'La cuisson en papillote ou au four sur plaque conserve tout le moelleux des filets de poisson et de volaille sans excès d’huile.',
                    'En dessert, les fruits rôtis aux épices (cannelle, vanille) avec un yaourt ou un carré de chocolat noir comblent l’envie de sucré en légèreté.',
                ],
                'stapleSearchTerms' => ['citron', 'courgette', 'tomate', 'pomme', 'carotte', 'poulet'],
                'relatedGuideSlugs' => ['planifier-repas-semaine', 'liste-de-courses-par-rayon'],
                'faq' => [
                    [
                        'question' => 'Comment sont sélectionnées les recettes Objectif légèreté sur Kookly ?',
                        'answer' => 'Elles privilégient un apport calorique maîtrisé par part, une belle proportion de végétaux et des modes de cuisson préservant la fraîcheur des ingrédients.',
                    ],
                    [
                        'question' => 'Les calories changent-elles quand j’ajuste le nombre de parts ?',
                        'answer' => 'La valeur par part reste votre repère nutritionnel constant, et chaque fiche recette affiche en direct le total calorique exact pour toute votre tablée.',
                    ],
                    [
                        'question' => 'Comment éviter les craquages de fin de journée ?',
                        'answer' => 'Planifier 4 ou 5 dîners légers mais rassasiants dans le semainier Kookly évite l’improvisation de 19 h 30 et les commandes de dernière minute.',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array{
     *     slug: string,
     *     label: string,
     *     title: string,
     *     kicker: string,
     *     emoji: string,
     *     metaDescription: string,
     *     lead: string,
     *     dietTag: DietTag|null,
     *     weightLoss: bool,
     *     principles: list<string>,
     *     tips: list<string>,
     *     stapleSearchTerms: list<string>,
     *     relatedGuideSlugs: list<string>,
     *     faq: list<array{question: string, answer: string}>
     * }|null
     */
    public function findPublicDietHub(string $slug): ?array
    {
        $normalized = mb_strtolower(trim($slug));

        return $this->publicDietHubs()[$normalized] ?? null;
    }

    /**
     * Sélections thématiques pré-filtrées (/recettes/selection/{slug}) :
     * - faciles-et-rapides : difficulté <= 2 et <= 35 min
     * - pas-cher-anti-gaspi : recettes économiques à liste courte
     * - dans-mon-placard : mode « Dans mon placard » avec AutoComplete pré-rempli et matching anti-gaspi.
     *
     * @return array<string, array{
     *     slug: string,
     *     label: string,
     *     title: string,
     *     kicker: string,
     *     emoji: string,
     *     metaDescription: string,
     *     lead: string,
     *     onlyEasy: bool,
     *     onlyBudget: bool,
     *     pantryMode: bool,
     *     defaultCupboardTerms: list<string>,
     *     highlights: list<string>
     * }>
     */
    public function thematicSelections(): array
    {
        return [
            'faciles-et-rapides' => [
                'slug' => 'faciles-et-rapides',
                'label' => 'Recettes faciles & rapides',
                'title' => 'Recettes faciles et rapides : prêtes en moins de 35 minutes',
                'kicker' => 'Difficulté 1–2/5 · Max 35 min',
                'emoji' => '⚡',
                'metaDescription' => 'Idées de recettes faciles et rapides pour le soir : plats maison prêts en 35 minutes maximum, gestes simples et ingrédients courants.',
                'lead' => 'Pas envie de passer la soirée derrière les fourneaux ? Toutes les recettes de cette page sont pré-filtrées sur une difficulté accessible (1 ou 2 sur 5) et moins de 35 minutes préparation + cuisson comprises.',
                'onlyEasy' => true,
                'onlyBudget' => false,
                'pantryMode' => false,
                'defaultCupboardTerms' => [],
                'highlights' => [
                    'Difficulté garantie 1/5 ou 2/5, idéale même pour débuter',
                    'Temps total inférieur ou égal à 35 minutes',
                    'Filtrable en direct par catégorie, mot-clé ou ingrédients du frigo',
                ],
            ],
            'pas-cher-anti-gaspi' => [
                'slug' => 'pas-cher-anti-gaspi',
                'label' => 'Recettes pas chères & anti-gaspi',
                'title' => 'Recettes pas chères & anti-gaspi : bien manger à petit budget',
                'kicker' => 'Petit budget · Peu d’ingrédients',
                'emoji' => '🪙',
                'metaDescription' => 'Sélection de recettes économiques, faciles et anti-gaspi : 7 ingrédients maximum, produits bruts abordables du quotidien et zéro gaspillage.',
                'lead' => 'Bien cuisiner sans alourdir le ticket de caisse : ces recettes misent sur des listes courtes (7 ingrédients maximum), une exécution simple et des produits économiques d’épicerie, de placard et de saison.',
                'onlyEasy' => false,
                'onlyBudget' => true,
                'pantryMode' => false,
                'defaultCupboardTerms' => [],
                'highlights' => [
                    'Maximum 7 ingrédients par recette pour limiter les achats',
                    'Majorité de produits de placard, d’épicerie et de fruits & légumes courants',
                    'Quantités ajustables au nombre exact de convives',
                ],
            ],
            'dans-mon-placard' => [
                'slug' => 'dans-mon-placard',
                'label' => 'Mode « Dans mon placard »',
                'title' => 'Mode « Dans mon placard » : recettes faciles, pas chères & anti-gaspi sans faire les courses',
                'kicker' => 'Mode Placard interactif · Anti-gaspi',
                'emoji' => '🥫',
                'metaDescription' => 'Activez le mode Dans mon placard : ajoutez ou retirez vos basiques du quotidien (œufs, pâtes, riz, farine, oignon, tomate) et cuisinez sans refaire les courses.',
                'lead' => 'Nous avons pré-chargé ci-dessous un fond de placard standard (œufs, pâtes, riz, farine, huile d’olive, ail, oignon, tomate, citron…). Ajoutez ou retirez librement des ingrédients : les recettes 100 % prêtes ou à 1 ingrédient près remontent en tête !',
                'onlyEasy' => false,
                'onlyBudget' => false,
                'pantryMode' => true,
                'defaultCupboardTerms' => [
                    'oeuf',
                    'farine',
                    'riz',
                    'pates',
                    'huile-d-olive',
                    'beurre',
                    'lait',
                    'oignon',
                    'ail',
                    'tomate',
                    'pomme-de-terre',
                    'carotte',
                    'citron',
                    'sucre',
                    'chocolat',
                ],
                'highlights' => [
                    'Fond de placard pré-rempli modifiable en un clic via AutoComplete',
                    'Tri intelligent : les recettes 100 % prêtes remontent immédiatement',
                    'Indication claire de l’unique ingrédient frais éventuellement manquant',
                ],
            ],
        ];
    }

    /**
     * @return array{
     *     slug: string,
     *     label: string,
     *     title: string,
     *     kicker: string,
     *     emoji: string,
     *     metaDescription: string,
     *     lead: string,
     *     onlyEasy: bool,
     *     onlyBudget: bool,
     *     pantryMode: bool,
     *     defaultCupboardTerms: list<string>,
     *     highlights: list<string>
     * }|null
     */
    public function findThematicSelection(string $slug): ?array
    {
        $normalized = mb_strtolower(trim($slug));

        return $this->thematicSelections()[$normalized] ?? null;
    }

    /**
     * Guides pratiques piliers (/guides et /guides/{slug}).
     *
     * @return array<string, array{
     *     slug: string,
     *     title: string,
     *     shortTitle: string,
     *     kicker: string,
     *     emoji: string,
     *     readingMinutes: int,
     *     metaDescription: string,
     *     lead: string,
     *     categorySlugs: list<string>,
     *     dietSlugs: list<string>,
     *     ingredientSearchTerms: list<string>,
     *     sections: list<array{id: string, heading: string, paragraphs: list<string>, tip: string}>
     * }>
     */
    public function guides(): array
    {
        return [
            'cuisine-anti-gaspi-frigo' => [
                'slug' => 'cuisine-anti-gaspi-frigo',
                'title' => 'Cuisine anti-gaspi : transformer le contenu du frigo en vrais repas gourmands',
                'shortTitle' => 'Cuisiner anti-gaspi avec son frigo',
                'kicker' => 'Anti-gaspi & économies',
                'emoji' => '🥗',
                'readingMinutes' => 5,
                'metaDescription' => 'Méthode concrète pour cuisiner les restes et légumes oubliés du frigo : associations gagnantes, conservation maline et recettes prêtes sans refaire les courses.',
                'lead' => 'Chaque semaine, quelques légumes entamés, deux œufs ou un reste de riz dorment au réfrigérateur. Avec trois réflexes simples, ces ingrédients deviennent vos meilleurs dîners maison.',
                'categorySlugs' => ['plats', 'entrees'],
                'dietSlugs' => ['vegan', 'sans-champignons', self::LIGHT_DIET_SLUG],
                'ingredientSearchTerms' => ['oeuf', 'courgette', 'carotte', 'riz', 'citron', 'tomate'],
                'sections' => [
                    [
                        'id' => 'inventaire-express',
                        'heading' => '1. Faire un inventaire visuel en deux minutes',
                        'paragraphs' => [
                            'Avant d’écrire une liste de courses ou d’ouvrir une application de livraison, regroupez sur l’étagère du milieu les produits frais à consommer dans les 48 heures : légumes un peu souples, herbes fraîches, produits laitiers ouverts ou restes cuits.',
                            'En saisissant ces quelques éléments dans l’outil Mon Frigo de Kookly (ou dans le filtre multi-ingrédients du catalogue), vous voyez remonter en tête les recettes 100 % prêtes et celles auxquelles il ne manque qu’un ou deux produits.',
                        ],
                        'tip' => 'Gardez une boîte « À cuisiner en priorité » bien visible à hauteur des yeux dans le réfrigérateur : on cuisine d’abord ce que l’on voit.',
                    ],
                    [
                        'id' => 'matrices-culinaires',
                        'heading' => '2. S’appuyer sur quatre formats de plats caméléons',
                        'paragraphs' => [
                            'Les poêlées rôties au four, les quiches ou frittatas, les veloutés de saison et les bols de céréales acceptent presque toutes les permutations de légumes. Une carotte solitaire, une demi-courgette et un oignon suffisent à lancer une base savoureuse.',
                            'Pensez également aux contrastes : un élément fondant (légume rôti, légumineuse), un liant gourmand (œuf, sauce au lait de coco, filet d’huile d’olive) et une touche finale croquante ou acidulée.',
                        ],
                        'tip' => 'Ne jetez plus les fanes tendres ni les herbes fatiguées : mixées avec de l’ail, de l’huile d’olive et un trait de citron, elles donnent un pesto minute irrésistible.',
                    ],
                    [
                        'id' => 'valoriser-les-restes',
                        'heading' => '3. Cuisiner une fois, manger deux fois grâce aux restes planifiés',
                        'paragraphs' => [
                            'Préparer volontairement 4 parts lorsqu’on dîne à 2 n’est pas du surplus, c’est du temps gagné pour le déjeuner du lendemain. Un plat mijoté ou un gratin développe même davantage ses arômes après une nuit au frais.',
                            'Dans le semainier Kookly, chaque repas dont le nombre de parts dépasse la taille de votre foyer signale automatiquement les portions restantes pour les placer sur un autre créneau sans gonfler la liste de courses.',
                        ],
                        'tip' => 'Refroidissez rapidement les plats cuisinés et placez-les en boîte hermétique dans les deux heures : ils se conservent ainsi sereinement 48 à 72 heures.',
                    ],
                ],
            ],
            'planifier-repas-semaine' => [
                'slug' => 'planifier-repas-semaine',
                'title' => 'Planifier ses menus de la semaine sans charge mentale : la méthode en 10 minutes',
                'shortTitle' => 'Planifier ses repas de la semaine',
                'kicker' => 'Organisation & sérénité',
                'emoji' => '📅',
                'readingMinutes' => 6,
                'metaDescription' => 'Apprenez à composer un planning de repas hebdomadaire équilibré, rapide et souple : alternance des temps de cuisine, gestion des restes et feuille de frigo A4.',
                'lead' => 'La fameuse question « Qu’est-ce qu’on mange ce soir ? » disparaît dès que la semaine repose sur une trame souple de 4 ou 5 recettes bien choisies plutôt que sur un calendrier rigide.',
                'categorySlugs' => ['plats', 'desserts'],
                'dietSlugs' => [self::LIGHT_DIET_SLUG, 'sans-gluten', 'sans-lactose'],
                'ingredientSearchTerms' => ['poulet', 'pates', 'riz', 'carotte', 'oignon', 'pomme'],
                'sections' => [
                    [
                        'id' => 'rythme-semaine',
                        'heading' => '1. Adapter la durée des recettes à l’énergie de chaque soirée',
                        'paragraphs' => [
                            'Une planification qui tient dans la durée respecte votre vrai emploi du temps : réservez les recettes express (15 à 25 minutes) aux soirs chargés de milieu de semaine, et gardez les plats mijotés ou la pâtisserie maison pour le week-end.',
                            'Chaque carte recette Kookly affiche d’un coup d’œil le temps total, la difficulté sur 5 et les calories par part afin d’équilibrer naturellement la semaine.',
                        ],
                        'tip' => 'Prévoyez toujours un « repas joker de placard » (pâtes, conserve de tomates, thon ou pois chiches) déplaçable à tout moment si un imprévu survient.',
                    ],
                    [
                        'id' => 'alternance-equilibre',
                        'heading' => '2. Varier les familles de plats pour éviter la lassitude',
                        'paragraphs' => [
                            'Une trame simple consiste à alterner : un plat végétarien coloré, une volaille ou un poisson au four, une grande soupe ou salade composée selon la saison, un plat de pâtes ou risotto réconfortant, puis une soirée restes ou tartines.',
                            'Vous recevez des proches le samedi ? Basculez ponctuellement en Mode Invités (4 parts) pour suspendre vos régimes personnels le temps d’un repas tout en conservant vos exclusions d’allergènes.',
                        ],
                        'tip' => 'Épinglez vos recettes préférées avec vos pastilles colorées (« Rapide », « Enfants », « Batch cooking ») dans votre carnet pour les retrouver en deux secondes.',
                    ],
                    [
                        'id' => 'feuille-frigo',
                        'heading' => '3. Afficher le menu sur le frigo pour impliquer tout le foyer',
                        'paragraphs' => [
                            'Un planning enfermé dans un téléphone reste souvent oublié. Une feuille claire aimantée sur la porte du réfrigérateur permet à chacun de lancer la préparation ou de sortir un ingrédient à l’avance.',
                            'Kookly génère en un clic une feuille de frigo A4 épurée avec vos créneaux midi/soir et un encadré dédié aux desserts et fournées de boulangerie du week-end.',
                        ],
                        'tip' => 'Notez sous le semainier les deux ingrédients les plus fragiles (herbes, poisson frais) afin de cuisiner ces recettes dès le début de semaine.',
                    ],
                ],
            ],
            'liste-de-courses-par-rayon' => [
                'slug' => 'liste-de-courses-par-rayon',
                'title' => 'Liste de courses par rayon & fond de placard idéal : gagner du temps et réduire le budget',
                'shortTitle' => 'Courses par rayon & fond de placard',
                'kicker' => 'Budget & efficacité',
                'emoji' => '🛒',
                'readingMinutes' => 5,
                'metaDescription' => 'Comment structurer sa liste de courses par rayon (Fruits & légumes, Frais, Protéines, Épicerie, Placard) et entretenir un fond de placard culinaire polyvalent.',
                'lead' => 'Faire ses courses sans allers-retours inutiles ni achats en double commence par deux alliés : un fond de placard bien pensé et une liste triée exactement dans l’ordre des rayons.',
                'categorySlugs' => ['entrees', 'plats', 'boulangerie'],
                'dietSlugs' => ['vegan', 'sans-gluten', self::LIGHT_DIET_SLUG],
                'ingredientSearchTerms' => ['huile-d-olive', 'ail', 'oignon', 'farine', 'riz', 'oeuf'],
                'sections' => [
                    [
                        'id' => 'cinq-rayons',
                        'heading' => '1. Pourquoi regrouper ses achats en 5 grands rayons',
                        'paragraphs' => [
                            'Une liste écrite recette après recette oblige à traverser trois fois le magasin pour chercher des oignons oubliés ou un sachet de farine, tout en multipliant les tentations d’achats impulsifs.',
                            'En agrégeant automatiquement les quantités identiques (grammes, millilitres, pièces) et en les classant en Fruits & légumes, Frais, Protéines, Épicerie et Placard, vous parcourez chaque allée une seule fois et terminez par la chaîne du froid.',
                        ],
                        'tip' => 'Déduisez systématiquement votre stock du frigo avant de partir : acheter uniquement le delta réel réduit le panier moyen de 15 à 25 %.',
                    ],
                    [
                        'id' => 'fond-de-placard',
                        'heading' => '2. Les 15 essentiels du placard qui sauvent tous les dîners',
                        'paragraphs' => [
                            'Un bon fond de cuisine rassemble une huile d’olive vierge, un vinaigre doux, moutarde, ail, oignons, riz, pâtes, farine, fécule, légumineuses ou tomates concassées, bouillon, lait de coco, chocolat pâtissier et quelques épices chaudes (cumin, curry, cannelle).',
                            'Dans notre index des ingrédients, ces incontournables sont repérés par la mention « Placard » : une fois en stock chez vous, des dizaines de recettes deviennent réalisables avec un seul produit frais.',
                        ],
                        'tip' => 'Rangez les épices et farines dans des bocaux transparents à l’abri de la lumière : vous repérez immédiatement ce qui arrive en fin de pot.',
                    ],
                    [
                        'id' => 'courses-saison',
                        'heading' => '3. Acheter juste la bonne quantité grâce à la mise à l’échelle',
                        'paragraphs' => [
                            'Beaucoup de gaspillage vient de recettes écrites pour 6 personnes alors que l’on cuisine pour 2. Convertir mentalement les doses au supermarché conduit souvent à suracheter.',
                            'Ajustez le nombre de parts de chaque repas avant d’éditer ou d’imprimer votre liste de courses A4 : toutes les quantités sont recalculées et arrondies proprement pour tomber juste.',
                        ],
                        'tip' => 'Pour les épices, la levure ou la pincée de sel non proportionnelles, Kookly conserve intelligemment une dose fixe afin de ne jamais fausser l’assaisonnement.',
                    ],
                ],
            ],
            'substitutions-en-cuisine' => [
                'slug' => 'substitutions-en-cuisine',
                'title' => 'Substitutions faciles en cuisine : par quoi remplacer œufs, crème, beurre ou farine ?',
                'shortTitle' => 'Substitutions & alternatives en cuisine',
                'kicker' => 'Technique & astuces de chef',
                'emoji' => '🥄',
                'readingMinutes' => 6,
                'metaDescription' => 'Guide pratique des équivalences culinaires pour remplacer un ingrédient manquant ou adapter une recette en version sans lactose, sans gluten ou vegan.',
                'lead' => 'Il vous manque un ingrédient au milieu d’une recette ou vous recevez un convive intolérant ? Comprendre le rôle d’un aliment (lier, lever, humidifier, dorer) permet de le remplacer sans jamais rater son plat.',
                'categorySlugs' => ['desserts', 'boulangerie', 'plats'],
                'dietSlugs' => ['vegan', 'sans-gluten', 'sans-lactose'],
                'ingredientSearchTerms' => ['oeuf', 'farine', 'pomme', 'lait-de-coco', 'huile-d-olive', 'chocolat'],
                'sections' => [
                    [
                        'id' => 'remplacer-oeufs',
                        'heading' => '1. Remplacer les œufs selon leur fonction dans la recette',
                        'paragraphs' => [
                            'Dans un cake, des muffins ou des pancakes, un œuf joue surtout un rôle de liant humide : 60 g de compote de pommes sans sucre ajouté ou une demi-banane écrasée assurent une mie tendre et moelleuse.',
                            'Dans une farce salée, des galettes de légumes ou un appareil à tarte, une cuillère à soupe de fécule délayée dans deux cuillères d’eau ou de boisson végétale maintient parfaitement la tenue à la découpe.',
                        ],
                        'tip' => 'Ajoutez une demi-cuillère à café de levure chimique supplémentaire lorsque vous remplacez plus de deux œufs dans un gâteau afin de préserver son gonflant.',
                    ],
                    [
                        'id' => 'remplacer-laitages',
                        'heading' => '2. Substituer le beurre, le lait et la crème fraîche',
                        'paragraphs' => [
                            'À volume égal (1 pour 1), les boissons d’avoine, d’amande ou de soja nature remplacent le lait dans toutes les pâtes à crêpes, béchamels, gratins et gâteaux. Pour les plats salés mijotés, le lait de coco ou la crème de soja cuisine supportent l’ébullition sans trancher.',
                            'Côté matières grasses, 100 g de beurre correspondent à environ 80 ml d’huile d’olive douce ou d’huile neutre en pâtisserie, ou à 100 g de purée d’amande pour des biscuits fondants.',
                        ],
                        'tip' => 'Sur les fiches recettes Kookly, repérez la mention « ou … » sous les tuiles d’ingrédients : elle indique l’alternative testée directement prévue pour ce plat.',
                    ],
                    [
                        'id' => 'remplacer-farine-ble',
                        'heading' => '3. Adapter la farine de blé dans les sauces et pâtisseries',
                        'paragraphs' => [
                            'Pour lier une sauce, une blanquette ou une crème dessert, remplacez la farine par moitié moins de fécule de maïs ou de pomme de terre : le résultat est plus léger, brillant et naturellement sans gluten.',
                            'Pour un gâteau ou une pâte sablée, combinez 70 % de farine de riz avec 30 % de poudre d’amande ou de fécule afin de retrouver l’équilibre entre structure et fondant.',
                        ],
                        'tip' => 'Tamisez toujours les farines sans gluten et laissez reposer les pâtes liquides 15 minutes : l’hydratation plus lente garantit une texture homogène.',
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array{
     *     slug: string,
     *     title: string,
     *     shortTitle: string,
     *     kicker: string,
     *     emoji: string,
     *     readingMinutes: int,
     *     metaDescription: string,
     *     lead: string,
     *     categorySlugs: list<string>,
     *     dietSlugs: list<string>,
     *     ingredientSearchTerms: list<string>,
     *     sections: list<array{id: string, heading: string, paragraphs: list<string>, tip: string}>
     * }|null
     */
    public function findGuide(string $slug): ?array
    {
        $normalized = mb_strtolower(trim($slug));

        return $this->guides()[$normalized] ?? null;
    }

    /**
     * Conseils éditoriaux contextualisés pour une fiche ingrédient (/ingredients/{slug}).
     *
     * @return array{
     *     intro: string,
     *     conservation: string,
     *     culinaryTip: string,
     *     relatedGuideSlugs: list<string>
     * }
     */
    public function describeIngredient(Ingredient $ingredient, int $recipeCount): array
    {
        $name = $ingredient->getName();
        $lower = mb_strtolower($name);
        $countSentence = $recipeCount > 1
            ? \sprintf('Retrouvez %d recettes maison mettant %s à l’honneur dans notre catalogue.', $recipeCount, $lower)
            : ($recipeCount === 1
                ? \sprintf('Découvrez notre recette maison préparée avec %s.', $lower)
                : \sprintf('Explorez nos conseils pour cuisiner %s au quotidien.', $lower));

        return match ($ingredient->getAisle()) {
            IngredientAisle::PRODUCE => [
                'intro' => \sprintf(
                    'Classé au rayon Fruits & légumes, %s apporte fraîcheur, fibres et couleur aux entrées comme aux plats mijotés. %s',
                    $lower,
                    $countSentence,
                ),
                'conservation' => 'Conservez les fruits et légumes frais dans le bac à humidité contrôlée du réfrigérateur (ou à température ambiante à l’abri de la lumière pour ceux qui craignent le froid), et cuisinez en priorité les pièces déjà entamées dans une poêlée ou un velouté anti-gaspi.',
                'culinaryTip' => 'Une cuisson vive au four ou à la poêle concentre les sucs naturels sans détremper la chair, tandis qu’un filet d’huile d’olive ou d’agrume en fin de dressage réveille toute sa fraîcheur.',
                'relatedGuideSlugs' => ['cuisine-anti-gaspi-frigo', 'liste-de-courses-par-rayon'],
            ],
            IngredientAisle::FRESH => [
                'intro' => \sprintf(
                    'Incontournable du rayon Frais, %s apporte onctuosité, liant et gourmandise aux préparations salées comme aux desserts maison. %s',
                    $lower,
                    $countSentence,
                ),
                'conservation' => 'Respectez la chaîne du froid dès le retour des courses, refermez soigneusement l’emballage après ouverture et placez les produits entamés sur l’étagère centrale pour les utiliser dans les 3 à 4 jours.',
                'culinaryTip' => 'Sortez l’ingrédient 10 à 15 minutes avant de pâtisser ou d’émulsionner une sauce : à température tempérée, il s’incorpore de façon beaucoup plus homogène.',
                'relatedGuideSlugs' => ['substitutions-en-cuisine', 'cuisine-anti-gaspi-frigo'],
            ],
            IngredientAisle::PROTEIN => [
                'intro' => \sprintf(
                    'Présent au rayon Protéines, %s structure les repas rassasiants du midi et du soir en s’associant aux légumes de saison et aux céréales. %s',
                    $lower,
                    $countSentence,
                ),
                'conservation' => 'Placez ce produit dans la zone la plus froide du réfrigérateur et planifiez sa cuisson en début de semaine dans votre semainier Kookly, ou congelez les portions excédentaires à plat.',
                'culinaryTip' => 'Épongez délicatement la surface avant de saisir dans une poêle bien chaude et laissez reposer quelques minutes après cuisson pour préserver tout le moelleux.',
                'relatedGuideSlugs' => ['planifier-repas-semaine', 'cuisine-anti-gaspi-frigo'],
            ],
            IngredientAisle::GROCERY => [
                'intro' => \sprintf(
                    'Valeur sûre du rayon Épicerie, %s constitue une base polyvalente pour composer des repas complets ou réussir vos pâtisseries maison. %s',
                    $lower,
                    $countSentence,
                ),
                'conservation' => 'Stockez au sec dans un bocal hermétique à l’abri de la chaleur et de l’humidité afin de préserver les arômes et d’éviter le gaspillage sur plusieurs mois.',
                'culinaryTip' => 'Pesez ou dosez selon le nombre exact de convives grâce au sélecteur de parts Kookly : vous évitez les restes mal calibrés tout en gardant un équilibre parfait.',
                'relatedGuideSlugs' => ['liste-de-courses-par-rayon', 'substitutions-en-cuisine'],
            ],
            IngredientAisle::PANTRY => [
                'intro' => \sprintf(
                    'Essentiel du fond de Placard, %s relève, parfume ou lie vos recettes du quotidien sans nécessiter de courses de dernière minute. %s',
                    $lower,
                    $countSentence,
                ),
                'conservation' => 'Gardez ce produit de placard bien fermé à l’abri de la lumière directe et de la vapeur de cuisson pour conserver toute son intensité aromatique.',
                'culinaryTip' => 'Ajoutez-le à votre stock « Mon Frigo & Placards » une bonne fois pour toutes : Kookly saura qu’il est déjà disponible chez vous lors du calcul de vos recettes prêtes.',
                'relatedGuideSlugs' => ['liste-de-courses-par-rayon', 'planifier-repas-semaine'],
            ],
        };
    }

    /**
     * @param list<array{label: string, url: string}> $breadcrumbs
     */
    public function breadcrumbJsonLd(array $breadcrumbs): string
    {
        $items = [];
        foreach ($breadcrumbs as $index => $crumb) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $crumb['label'],
                'item' => $crumb['url'],
            ];
        }

        return (string) json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param list<array{question: string, answer: string}> $faq
     */
    public function faqJsonLd(array $faq): string
    {
        $entities = [];
        foreach ($faq as $entry) {
            $entities[] = [
                '@type' => 'Question',
                'name' => $entry['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $entry['answer'],
                ],
            ];
        }

        return (string) json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $entities,
        ], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array{title: string, metaDescription: string} $guide
     */
    public function articleJsonLd(array $guide, string $canonicalUrl): string
    {
        return (string) json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $guide['title'],
            'description' => $guide['metaDescription'],
            'inLanguage' => 'fr-FR',
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => $canonicalUrl,
            ],
            'author' => [
                '@type' => 'Organization',
                'name' => 'Kookly',
            ],
            'publisher' => [
                '@type' => 'Organization',
                'name' => 'Kookly',
            ],
        ], \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }
}
