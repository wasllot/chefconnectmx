<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

/**
 * Aliados, menús y reseñas de demostración (los mismos de `src/infrastructure/dev/demo-data.ts`). Las personas, textos y
 * precios son inventados; los precios no son una propuesta de negocio. Cada aliado cumple la lista de verificación de
 * publicación (biografía de 80–120 palabras, 3–4 paquetes válidos, zonas, CLABE, horario y 3 fotos de `DemoMedia`).
 *
 * Paquete: `tiers` = [desde, hasta, pesos por persona]; `courses[].dishes` = [categoría, nombre en español, nombre en inglés].
 */
final class DemoCatalog
{
    public const ALLIES = [
        [
            'email' => 'mariana@chefconnect.test',
            'name' => 'Mariana Ortega',
            'type' => 'chef',
            'slug' => 'mariana-ortega',
            'headlineEs' => 'Cocina mexicana de mar con técnica de autor',
            'headlineEn' => 'Coastal Mexican cuisine with a signature touch',
            'bioEs' => 'Crecí entre mercados y lanchas en San Pancho. Después de trabajar en cocinas de Guadalajara y Ciudad de México volví a la bahía para cocinar con lo que trae el mar cada mañana. Mis cenas son íntimas, de temporada y sin prisa: llevo ingredientes, equipo y cocino frente a ti para que la casa se convierta en tu restaurante favorito. Atiendo cenas de dos a doce personas y siempre confirmo contigo alergias, preferencias y el ritmo que quieres para la noche antes de comprar un solo ingrediente.',
            'bioEn' => 'I grew up among markets and fishing boats in San Pancho. After working in kitchens in Guadalajara and Mexico City I came back to the bay to cook with whatever the sea brings each morning. My dinners are intimate, seasonal and unhurried: I bring the ingredients and equipment and cook in front of you so your villa becomes your favorite restaurant. I serve dinners for two to twelve guests and always confirm allergies, preferences and the pace you want for the evening with you before buying a single ingredient.',
            'years' => 12,
            'languages' => ['Español', 'English'],
            'zones' => ['san-pancho', 'sayulita', 'punta-de-mita'],
            'cuisines' => ['mexicana', 'mariscos', 'fusion'],
            'weekdays' => [3, 4, 5, 6, 7],
            'hours' => ['12:00', '24:00'],
            'packages' => [
                [
                    'es' => 'Cena Degustación de la Bahía',
                    'en' => 'Bay Tasting Dinner',
                    'descEs' => 'Tres tiempos con producto fresco del día.',
                    'descEn' => 'Three courses with the day’s fresh catch.',
                    'minutes' => 180,
                    'guests' => [2, 10],
                    'tiers' => [[2, 4, 1650], [5, 10, 1450]],
                    'courses' => [
                        [
                            'es' => 'Entrada', 'en' => 'Starter', 'mode' => 'choose_n', 'choose' => 1,
                            'dishes' => [
                                ['starter', 'Ceviche de pescado del día', 'Catch-of-the-day ceviche'],
                                ['starter', 'Tostada de atún con aguacate', 'Tuna tostada with avocado'],
                                ['starter', 'Sopa de tortilla ahumada', 'Smoked tortilla soup'],
                            ],
                        ],
                        [
                            'es' => 'Plato fuerte', 'en' => 'Main', 'mode' => 'choose_n', 'choose' => 1,
                            'dishes' => [
                                ['main', 'Pescado zarandeado', 'Grilled zarandeado fish'],
                                ['main', 'Filete en mole negro', 'Beef tenderloin in black mole'],
                                ['main', 'Camarones al ajillo con arroz', 'Garlic shrimp with rice'],
                            ],
                        ],
                        [
                            'es' => 'Postre', 'en' => 'Dessert', 'mode' => 'choose_n', 'choose' => 1,
                            'dishes' => [
                                ['dessert', 'Flan de coco', 'Coconut flan'],
                                ['dessert', 'Pay de limón', 'Key lime pie'],
                            ],
                        ],
                    ],
                ],
                [
                    'es' => 'Paquete VIP',
                    'en' => 'VIP Package',
                    'descEs' => 'Una experiencia completa de cuatro horas con entrada, plato fuerte y postre.',
                    'descEn' => 'A complete four-hour experience with starter, main and dessert.',
                    'minutes' => 240,
                    'guests' => [2, 12],
                    'tiers' => [[2, 4, 2400], [5, 12, 2100]],
                    'courses' => [
                        [
                            'es' => 'Entradas de bienvenida', 'en' => 'Welcome bites', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [
                                ['starter', 'Ceviche de pescado del día', 'Catch-of-the-day ceviche'],
                                ['starter', 'Tostada de atún con aguacate', 'Tuna tostada with avocado'],
                            ],
                        ],
                        [
                            'es' => 'Plato fuerte', 'en' => 'Main', 'mode' => 'choose_n', 'choose' => 1,
                            'dishes' => [
                                ['main', 'Pescado zarandeado', 'Grilled zarandeado fish'],
                                ['main', 'Filete en mole negro', 'Beef tenderloin in black mole'],
                            ],
                        ],
                        [
                            'es' => 'Postre', 'en' => 'Dessert', 'mode' => 'choose_n', 'choose' => 1,
                            'dishes' => [
                                ['dessert', 'Flan de coco', 'Coconut flan'],
                                ['dessert', 'Pay de limón', 'Key lime pie'],
                            ],
                        ],
                    ],
                ],
                [
                    'es' => 'Taquiza Gourmet',
                    'en' => 'Gourmet Taco Night',
                    'descEs' => 'Tacos de autor para grupos grandes, todo incluido.',
                    'descEn' => 'Signature tacos for larger groups, all included.',
                    'minutes' => 150,
                    'guests' => [4, 20],
                    'tiers' => [[4, 8, 750], [9, 20, 650]],
                    'courses' => [
                        [
                            'es' => 'Tacos', 'en' => 'Tacos', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [
                                ['main', 'Tacos de pescado estilo Baja', 'Baja-style fish tacos'],
                                ['main', 'Tacos de cochinita pibil', 'Cochinita pibil tacos'],
                            ],
                        ],
                        [
                            'es' => 'Postre', 'en' => 'Dessert', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [['dessert', 'Churros con cajeta', 'Churros with cajeta']],
                        ],
                    ],
                ],
            ],
        ],
        [
            'email' => 'alejandro@chefconnect.test',
            'name' => 'Alejandro Ruiz',
            'type' => 'chef',
            'slug' => 'alejandro-ruiz',
            'headlineEs' => 'Cocina italiana y mediterránea para cenas privadas',
            'headlineEn' => 'Italian and Mediterranean private dining',
            'bioEs' => 'Estudié cocina en Bolonia y pasé siete años entre Toscana y Barcelona antes de instalarme en Puerto Vallarta. Hago pasta fresca a mano, platos al horno de leña portátil y menús mediterráneos pensados para compartir. Me encanta adaptar cada cena a la ocasión: aniversarios, despedidas o una noche tranquila en familia. Llego con todo listo, cocino en tu cocina o en el jardín, dejo el espacio impecable y me quedo para explicar cada plato si lo deseas. Mi prioridad es que tú disfrutes la mesa.',
            'bioEn' => 'I studied cooking in Bologna and spent seven years between Tuscany and Barcelona before settling in Puerto Vallarta. I make fresh pasta by hand, dishes from a portable wood oven and Mediterranean menus designed to share. I love tailoring each dinner to the occasion: anniversaries, farewells or a quiet night with family. I arrive with everything ready, cook in your kitchen or garden, leave the space spotless and stay to explain each dish if you wish. My priority is that you enjoy the table.',
            'years' => 9,
            'languages' => ['Español', 'English', 'Italiano'],
            'zones' => ['puerto-vallarta', 'nuevo-nayarit', 'bucerias'],
            'cuisines' => ['italiana', 'mediterranea'],
            'weekdays' => [2, 3, 4, 5, 6],
            'hours' => ['17:00', '24:00'],
            'packages' => [
                [
                    'es' => 'Cena Italiana Clásica',
                    'en' => 'Classic Italian Dinner',
                    'descEs' => 'Antipasto, pasta fresca y postre.',
                    'descEn' => 'Antipasto, fresh pasta and dessert.',
                    'minutes' => 180,
                    'guests' => [2, 8],
                    'tiers' => [[2, 4, 1500], [5, 8, 1300]],
                    'courses' => [
                        [
                            'es' => 'Antipasto', 'en' => 'Antipasto', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [
                                ['starter', 'Burrata con tomates', 'Burrata with tomatoes'],
                                ['starter', 'Bruschetta de hongos', 'Mushroom bruschetta'],
                            ],
                        ],
                        [
                            'es' => 'Pasta', 'en' => 'Pasta', 'mode' => 'choose_n', 'choose' => 1,
                            'dishes' => [
                                ['main', 'Tagliatelle al ragú', 'Tagliatelle al ragù'],
                                ['main', 'Ravioli de ricotta y limón', 'Ricotta and lemon ravioli'],
                                ['main', 'Spaghetti alle vongole', 'Spaghetti alle vongole'],
                            ],
                        ],
                        [
                            'es' => 'Postre', 'en' => 'Dessert', 'mode' => 'choose_n', 'choose' => 1,
                            'dishes' => [
                                ['dessert', 'Tiramisú', 'Tiramisù'],
                                ['dessert', 'Panna cotta de frutos rojos', 'Berry panna cotta'],
                            ],
                        ],
                    ],
                ],
                [
                    'es' => 'Mediterráneo para Compartir',
                    'en' => 'Mediterranean to Share',
                    'descEs' => 'Mesa larga con platos al centro.',
                    'descEn' => 'A long table with dishes to share.',
                    'minutes' => 210,
                    'guests' => [4, 14],
                    'tiers' => [[4, 8, 1750], [9, 14, 1550]],
                    'courses' => [
                        [
                            'es' => 'Mezze', 'en' => 'Mezze', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [
                                ['starter', 'Hummus y pan de pita', 'Hummus and pita'],
                                ['starter', 'Pulpo a la parrilla', 'Grilled octopus'],
                            ],
                        ],
                        [
                            'es' => 'Platos al centro', 'en' => 'Shared mains', 'mode' => 'choose_n', 'choose' => 2,
                            'dishes' => [
                                ['main', 'Cordero braseado', 'Braised lamb'],
                                ['main', 'Paella de mariscos', 'Seafood paella'],
                                ['main', 'Verduras al horno de leña', 'Wood-fired vegetables'],
                            ],
                        ],
                        [
                            'es' => 'Postre', 'en' => 'Dessert', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [['dessert', 'Tarta de almendra', 'Almond tart']],
                        ],
                    ],
                ],
                [
                    'es' => 'Pasta Fresca en Vivo',
                    'en' => 'Live Fresh Pasta',
                    'descEs' => 'Una clase-cena: amasamos juntos y cenamos.',
                    'descEn' => 'A class-dinner: we make it together and dine.',
                    'minutes' => 180,
                    'guests' => [2, 8],
                    'tiers' => [[2, 8, 1400]],
                    'courses' => [
                        [
                            'es' => 'Taller de pasta', 'en' => 'Pasta workshop', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [['main', 'Pasta fresca a mano', 'Hand-made fresh pasta']],
                        ],
                        [
                            'es' => 'Postre', 'en' => 'Dessert', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [['dessert', 'Tiramisú', 'Tiramisù']],
                        ],
                    ],
                ],
            ],
        ],
        [
            'email' => 'diego@chefconnect.test',
            'name' => 'Diego Salazar',
            'type' => 'mixologist',
            'slug' => 'diego-salazar',
            'headlineEs' => 'Coctelería de autor con agaves y frutas de la costa',
            'headlineEn' => 'Signature cocktails with agave and coastal fruit',
            'bioEs' => 'Llevo once años detrás de la barra, de hoteles boutique en Vallarta a bares de coctelería en Guadalajara. Trabajo con mezcal, raicilla y tequila de productores pequeños, y con frutas y hierbas de la costa. Armo una barra completa en tu evento: cristalería, hielo, técnica y un menú pensado para tus invitados. Cada evento incluye una carta corta con opciones sin alcohol, y ajusto la dulzura y la fuerza de cada coctel para que todos los invitados disfruten la noche con calma.',
            'bioEn' => 'I have spent eleven years behind the bar, from boutique hotels in Vallarta to cocktail bars in Guadalajara. I work with mezcal, raicilla and tequila from small producers, plus fruit and herbs from the coast. I set up a full bar at your event: glassware, ice, technique and a menu designed for your guests. Every event includes a short menu with alcohol-free options, and I adjust the sweetness and strength of each cocktail so every guest can enjoy the evening comfortably.',
            'years' => 11,
            'languages' => ['Español', 'English'],
            'zones' => ['puerto-vallarta', 'nuevo-nayarit', 'bucerias'],
            'cuisines' => ['cocteleria'],
            'weekdays' => [4, 5, 6, 7],
            'hours' => ['18:00', '24:00'],
            'packages' => [
                [
                    'es' => 'Barra de Autor (3 cocteles)',
                    'en' => 'Signature Bar (3 cocktails)',
                    'descEs' => 'Tres cocteles de autor por invitado.',
                    'descEn' => 'Three signature cocktails per guest.',
                    'minutes' => 180,
                    'guests' => [6, 30],
                    'tiers' => [[6, 14, 520], [15, 30, 450]],
                    'courses' => [
                        [
                            'es' => 'Coctel de bienvenida', 'en' => 'Welcome cocktail', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [['drink', 'Paloma de jamaica', 'Hibiscus paloma']],
                        ],
                        [
                            'es' => 'Cocteles a elegir', 'en' => 'Cocktails to choose', 'mode' => 'choose_n', 'choose' => 2,
                            'dishes' => [
                                ['drink', 'Margarita de tamarindo', 'Tamarind margarita'],
                                ['drink', 'Mezcal Negroni', 'Mezcal Negroni'],
                                ['drink', 'Mojito de coco', 'Coconut mojito'],
                                ['drink', 'Old Fashioned de raicilla', 'Raicilla Old Fashioned'],
                            ],
                        ],
                    ],
                ],
                [
                    'es' => 'Barra Premium (5 cocteles)',
                    'en' => 'Premium Bar (5 cocktails)',
                    'descEs' => 'Cinco cocteles y un brindis con destilados premium.',
                    'descEn' => 'Five cocktails and a toast with premium spirits.',
                    'minutes' => 240,
                    'guests' => [6, 30],
                    'tiers' => [[6, 14, 780], [15, 30, 690]],
                    'courses' => [
                        [
                            'es' => 'Brindis', 'en' => 'Toast', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [['drink', 'Tequila reposado en copita', 'Reposado tequila shot']],
                        ],
                        [
                            'es' => 'Cocteles a elegir', 'en' => 'Cocktails to choose', 'mode' => 'choose_n', 'choose' => 4,
                            'dishes' => [
                                ['drink', 'Margarita de tamarindo', 'Tamarind margarita'],
                                ['drink', 'Mezcal Negroni', 'Mezcal Negroni'],
                                ['drink', 'Mojito de coco', 'Coconut mojito'],
                                ['drink', 'Old Fashioned de raicilla', 'Raicilla Old Fashioned'],
                                ['drink', 'Espresso Martini', 'Espresso Martini'],
                            ],
                        ],
                    ],
                ],
                [
                    'es' => 'Taller de Mixología',
                    'en' => 'Mixology Workshop',
                    'descEs' => 'Aprendan a preparar tres cocteles clásicos.',
                    'descEn' => 'Learn to make three classic cocktails.',
                    'minutes' => 150,
                    'guests' => [4, 12],
                    'tiers' => [[4, 12, 650]],
                    'courses' => [
                        [
                            'es' => 'Taller', 'en' => 'Workshop', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [
                                ['drink', 'Margarita clásica', 'Classic margarita'],
                                ['drink', 'Old Fashioned', 'Old Fashioned'],
                                ['drink', 'Daiquiri', 'Daiquiri'],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        [
            'email' => 'lucia@chefconnect.test',
            'name' => 'Lucía Andrade',
            'type' => 'sommelier',
            'slug' => 'lucia-andrade',
            'headlineEs' => 'Catas y maridajes con vinos mexicanos y del mundo',
            'headlineEn' => 'Tastings and pairings with Mexican and world wines',
            'bioEs' => 'Sommelier certificada con ocho años de experiencia entre Valle de Guadalupe y la Riviera Nayarit. Diseño catas y maridajes que cuentan una historia: de dónde viene cada vino, cómo se hizo y por qué combina con lo que cenas. Me adapto a tu nivel, ya seas principiante curioso o coleccionista, y siempre con buen humor. Llevo copas, hielo y todo lo necesario, abro cada botella frente a ti y dejo notas de cata impresas para que recuerdes tus favoritos mucho después de la cena.',
            'bioEn' => 'Certified sommelier with eight years of experience between Valle de Guadalupe and the Riviera Nayarit. I design tastings and pairings that tell a story: where each wine comes from, how it was made and why it matches what you are eating. I adapt to your level, whether you are a curious beginner or a collector, always with good humor. I bring glasses, ice and everything needed, open each bottle in front of you and leave printed tasting notes so you remember your favorites long after dinner.',
            'years' => 8,
            'languages' => ['Español', 'English', 'Français'],
            'zones' => ['punta-de-mita', 'sayulita', 'san-pancho', 'bucerias'],
            'cuisines' => ['vinos'],
            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'hours' => ['16:00', '23:00'],
            'packages' => [
                [
                    'es' => 'Cata de Vinos Mexicanos',
                    'en' => 'Mexican Wine Tasting',
                    'descEs' => 'Cuatro etiquetas de Baja y Querétaro con quesos.',
                    'descEn' => 'Four labels from Baja and Querétaro with cheeses.',
                    'minutes' => 120,
                    'guests' => [2, 12],
                    'tiers' => [[2, 6, 980], [7, 12, 850]],
                    'courses' => [
                        [
                            'es' => 'Vinos', 'en' => 'Wines', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [
                                ['wine', 'Blanco de Valle de Guadalupe', 'Valle de Guadalupe white'],
                                ['wine', 'Rosado de Querétaro', 'Querétaro rosé'],
                                ['wine', 'Tinto de Baja', 'Baja red'],
                                ['wine', 'Espumoso mexicano', 'Mexican sparkling'],
                            ],
                        ],
                    ],
                ],
                [
                    'es' => 'Maridaje de Cinco Tiempos',
                    'en' => 'Five-Course Pairing',
                    'descEs' => 'Cinco vinos para acompañar la cena de tu chef.',
                    'descEn' => 'Five wines to accompany your chef’s dinner.',
                    'minutes' => 210,
                    'guests' => [2, 10],
                    'tiers' => [[2, 5, 1350], [6, 10, 1200]],
                    'courses' => [
                        [
                            'es' => 'Vinos del maridaje', 'en' => 'Pairing wines', 'mode' => 'all_included', 'choose' => null,
                            'dishes' => [
                                ['wine', 'Espumoso de bienvenida', 'Welcome sparkling'],
                                ['wine', 'Blanco fresco', 'Crisp white'],
                                ['wine', 'Rosado seco', 'Dry rosé'],
                                ['wine', 'Tinto de cuerpo medio', 'Medium-bodied red'],
                                ['wine', 'Vino de postre', 'Dessert wine'],
                            ],
                        ],
                    ],
                ],
                [
                    'es' => 'Cata de Burbujas al Atardecer',
                    'en' => 'Sunset Bubbles Tasting',
                    'descEs' => 'Una selección de espumosos frente al mar.',
                    'descEn' => 'A selection of sparkling wines by the sea.',
                    'minutes' => 90,
                    'guests' => [2, 16],
                    'tiers' => [[2, 8, 760], [9, 16, 650]],
                    'courses' => [
                        [
                            'es' => 'Espumosos', 'en' => 'Sparklings', 'mode' => 'choose_n', 'choose' => 3,
                            'dishes' => [
                                ['wine', 'Brut mexicano', 'Mexican brut'],
                                ['wine', 'Cava español', 'Spanish cava'],
                                ['wine', 'Prosecco', 'Prosecco'],
                                ['wine', 'Champagne', 'Champagne'],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ];

    /** Reseñas de ejemplo: cada una cuelga de una reserva concluida ficticia (una reseña exige una reserva). */
    public const REVIEWS = [
        ['ally' => 'mariana-ortega', 'rating' => 5, 'comment' => 'Una cena inolvidable: el pescado zarandeado estaba espectacular y Mariana fue muy cálida.', 'reviewer' => 'Sofía Herrera'],
        ['ally' => 'mariana-ortega', 'rating' => 5, 'comment' => 'Perfect night at our villa. Everything was fresh and beautifully presented.', 'reviewer' => 'Daniel Carter'],
        ['ally' => 'diego-salazar', 'rating' => 5, 'comment' => 'La barra fue el centro de la fiesta. Cocteles originales y un servicio impecable.', 'reviewer' => 'Paola Jiménez'],
        ['ally' => 'lucia-andrade', 'rating' => 4, 'comment' => 'Aprendimos muchísimo y descubrimos vinos mexicanos que no conocíamos.', 'reviewer' => 'Andrés Ledesma'],
    ];

    /**
     * Detalle del equipo que lleva cada tipo de aliado (`included_equipment_{es,en}`): [es, en]. Concuerda con el reparto
     * estándar de «qué incluye» (al chef no se le atribuye la cristalería, que en su caso va aparte).
     */
    public const EQUIPMENT = [
        'chef' => ['Cuchillos, utensilios y equipo de emplatado', 'Knives, utensils and plating equipment'],
        'mixologist' => ['Barra móvil, cocteleras e hielo', 'Mobile bar, shakers and ice'],
        'sommelier' => ['Decantadores, sacacorchos y enfriadores', 'Decanters, corkscrews and wine coolers'],
    ];

    /** Texto de equipo que tuvieron todos los paquetes de demostración antes de F5 (contradecía «vajilla aparte»). */
    public const LEGACY_EQUIPMENT_ES = 'Ingredientes, equipo, cristalería y montaje';

    /** CLABE ficticias (con dígito verificador válido) para que los aliados de demostración puedan cobrar. */
    public const CLABES = [
        'mariana-ortega' => '012180000000000015',
        'alejandro-ruiz' => '012180000000000028',
        'diego-salazar' => '012180000000000031',
        'lucia-andrade' => '012180000000000044',
    ];

    /** Cuentas que no son aliados: [correo, nombre, rol]. */
    public const ACCOUNTS = [
        ['admin@chefconnect.test', 'Equipo ChefConnectMX', 'admin'],
        ['editor@chefconnect.test', 'Edición de contenido', 'editor'],
        ['comensal@chefconnect.test', 'Valeria Moreno', 'diner'],
    ];

    /** @return list<string> */
    public static function allySlugs(): array
    {
        return array_map(static fn (array $ally): string => $ally['slug'], self::ALLIES);
    }

    /** Correo de quien dejó una reseña de ejemplo: «Sofía Herrera» → `sof.a.herrera@chefconnect.test` (como el TS). */
    public static function reviewerEmail(string $name): string
    {
        return (string) preg_replace('/[^a-z]+/', '.', mb_strtolower($name)).'@chefconnect.test';
    }
}
