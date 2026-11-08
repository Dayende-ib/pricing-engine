<?php

/*
|--------------------------------------------------------------------------
| Catalogue de connaissances du moteur IA local
|--------------------------------------------------------------------------
|
| Le moteur IA fonctionne 100 % hors ligne : il analyse la description d'un
| projet avec ce catalogue (mots-clés, heures de référence, coûts types).
| Pour qu'il "apprenne" un nouveau domaine, il suffit d'ajouter une entrée ici.
|
| Les mots-clés sont comparés sans accents ni majuscules.
|
| Chaque fonctionnalité :
|   label      Nom affiché dans le devis
|   keywords   Mots ou expressions qui déclenchent la détection
|   hours      Heures de référence pour une unité
|   complexity low | normal | high | very_high
|   unit       (optionnel) Mot qui sert à détecter une quantité ("5 pages")
|   max_qty    (optionnel) Quantité maximale acceptée
|   integration (optionnel) true si dépend d'un service tiers (augmente le risque)
|   realtime   (optionnel) true si temps réel (augmente la complexité)
|
*/

return [

    // Coûts exprimés en euros, convertis dans la devise du projet.
    'currency_rates' => [
        'EUR' => 1.0,
        'USD' => 1.08,
        'XOF' => 655.957,
    ],

    // Productivité utilisée pour estimer la durée (heures facturables par mois).
    'hours_per_month' => 110,

    // Heures par jour ouvré, utilisé pour comparer charge et échéance.
    'hours_per_day' => 6,

    'features' => [
        'auth' => [
            'label' => 'Comptes utilisateurs et authentification',
            'keywords' => ['connexion', 'authentification', 'login', 'inscription', 'compte utilisateur', 'comptes utilisateurs', 'espace client', 'espace membre', 'mot de passe', 'se connecter'],
            'hours' => 16, 'complexity' => 'normal',
        ],
        'roles' => [
            'label' => 'Rôles et permissions',
            'keywords' => ['roles', 'role', 'permissions', 'droits d\'acces', 'profils utilisateurs', 'multi-utilisateurs', 'multi utilisateurs'],
            'hours' => 14, 'complexity' => 'normal',
        ],
        'admin' => [
            'label' => 'Back-office d\'administration',
            'keywords' => ['back-office', 'back office', 'backoffice', 'administration', 'espace admin', 'interface admin', 'panneau admin', 'gestion des contenus'],
            'hours' => 30, 'complexity' => 'normal',
        ],
        'dashboard' => [
            'label' => 'Tableau de bord et statistiques',
            'keywords' => ['tableau de bord', 'dashboard', 'statistiques', 'indicateurs', 'kpi', 'graphiques'],
            'hours' => 24, 'complexity' => 'normal',
        ],
        'pages' => [
            'label' => 'Pages de contenu',
            'keywords' => ['pages', 'page d\'accueil', 'site vitrine', 'site web', 'site internet', 'presentation de l\'entreprise', 'a propos'],
            'hours' => 4, 'complexity' => 'low', 'unit' => 'pages', 'max_qty' => 30, 'default_qty' => 5,
        ],
        'contact' => [
            'label' => 'Formulaire de contact',
            'keywords' => ['formulaire de contact', 'formulaire', 'contactez-nous', 'nous contacter'],
            'hours' => 5, 'complexity' => 'low',
        ],
        'blog' => [
            'label' => 'Blog et gestion d\'articles',
            'keywords' => ['blog', 'articles', 'actualites', 'cms', 'publication de contenu'],
            'hours' => 18, 'complexity' => 'normal',
        ],
        'gallery' => [
            'label' => 'Galerie photos et vidéos',
            'keywords' => ['galerie', 'photos', 'portfolio', 'videos', 'mediatheque'],
            'hours' => 10, 'complexity' => 'low',
        ],
        'catalog' => [
            'label' => 'Catalogue de produits',
            'keywords' => ['catalogue', 'produits', 'boutique', 'e-commerce', 'ecommerce', 'vente en ligne', 'fiches produits'],
            'hours' => 28, 'complexity' => 'normal',
        ],
        'cart' => [
            'label' => 'Panier et commande',
            'keywords' => ['panier', 'commande en ligne', 'commandes', 'checkout', 'passer commande'],
            'hours' => 24, 'complexity' => 'normal',
        ],
        'payment_card' => [
            'label' => 'Paiement en ligne par carte',
            'keywords' => ['paiement en ligne', 'carte bancaire', 'stripe', 'paypal', 'paiement par carte', 'cinetpay', 'paystack'],
            'hours' => 20, 'complexity' => 'high', 'integration' => true,
        ],
        'mobile_money' => [
            'label' => 'Paiement Mobile Money',
            'keywords' => ['mobile money', 'orange money', 'wave', 'mtn money', 'moov money', 'paiement mobile', 'm-pesa', 'mpesa', 'airtel money'],
            'hours' => 24, 'complexity' => 'high', 'integration' => true,
        ],
        'invoicing' => [
            'label' => 'Facturation et devis',
            'keywords' => ['facture', 'factures', 'facturation', 'devis', 'invoice'],
            'hours' => 22, 'complexity' => 'normal',
        ],
        'stock' => [
            'label' => 'Gestion de stock',
            'keywords' => ['stock', 'inventaire', 'entrepot', 'approvisionnement'],
            'hours' => 26, 'complexity' => 'normal',
        ],
        'delivery' => [
            'label' => 'Suivi des livraisons',
            'keywords' => ['livraison', 'livreur', 'suivi de colis', 'suivi de commande', 'expedition'],
            'hours' => 22, 'complexity' => 'high',
        ],
        'booking' => [
            'label' => 'Réservation et prise de rendez-vous',
            'keywords' => ['reservation', 'reservations', 'rendez-vous', 'rendez vous', 'booking', 'calendrier', 'planning', 'agenda'],
            'hours' => 28, 'complexity' => 'high',
        ],
        'subscription' => [
            'label' => 'Abonnements récurrents',
            'keywords' => ['abonnement', 'abonnements', 'paiement recurrent', 'souscription'],
            'hours' => 22, 'complexity' => 'high', 'integration' => true,
        ],
        'marketplace' => [
            'label' => 'Multi-vendeurs (marketplace)',
            'keywords' => ['marketplace', 'multi-vendeurs', 'multi vendeurs', 'plusieurs vendeurs', 'vendeurs multiples'],
            'hours' => 60, 'complexity' => 'very_high',
        ],
        'search' => [
            'label' => 'Recherche et filtres avancés',
            'keywords' => ['recherche', 'filtres', 'filtrer', 'moteur de recherche'],
            'hours' => 12, 'complexity' => 'normal',
        ],
        'notifications' => [
            'label' => 'Notifications (email, push)',
            'keywords' => ['notification', 'notifications', 'alertes', 'rappels', 'emails automatiques', 'push'],
            'hours' => 12, 'complexity' => 'normal',
        ],
        'sms' => [
            'label' => 'Envoi de SMS',
            'keywords' => ['sms', 'whatsapp'],
            'hours' => 10, 'complexity' => 'normal', 'integration' => true,
        ],
        'chat' => [
            'label' => 'Messagerie / chat',
            'keywords' => ['chat', 'messagerie', 'discussion en direct', 'messages instantanes'],
            'hours' => 36, 'complexity' => 'high', 'realtime' => true,
        ],
        'realtime' => [
            'label' => 'Mises à jour en temps réel',
            'keywords' => ['temps reel', 'realtime', 'real-time', 'websocket', 'en direct'],
            'hours' => 20, 'complexity' => 'high', 'realtime' => true,
        ],
        'geoloc' => [
            'label' => 'Cartographie et géolocalisation',
            'keywords' => ['geolocalisation', 'gps', 'carte interactive', 'google maps', 'localisation', 'cartographie', 'itineraire'],
            'hours' => 22, 'complexity' => 'high', 'integration' => true,
        ],
        'export' => [
            'label' => 'Exports PDF et Excel',
            'keywords' => ['export', 'exporter', 'pdf', 'excel', 'csv', 'rapports', 'rapport'],
            'hours' => 12, 'complexity' => 'normal',
        ],
        'import' => [
            'label' => 'Import de données',
            'keywords' => ['import', 'importer', 'import de donnees', 'reprise de donnees'],
            'hours' => 12, 'complexity' => 'normal',
        ],
        'upload' => [
            'label' => 'Téléversement de fichiers',
            'keywords' => ['upload', 'televersement', 'telecharger des fichiers', 'pieces jointes', 'documents'],
            'hours' => 8, 'complexity' => 'low',
        ],
        'multilang' => [
            'label' => 'Site multilingue',
            'keywords' => ['multilingue', 'langues', 'traduction', 'bilingue', 'francais et anglais'],
            'hours' => 8, 'complexity' => 'normal', 'unit' => 'langues', 'max_qty' => 8, 'default_qty' => 2,
        ],
        'api' => [
            'label' => 'API REST',
            'keywords' => ['api', 'webservice', 'web service', 'rest', 'endpoints'],
            'hours' => 30, 'complexity' => 'normal',
        ],
        'integration' => [
            'label' => 'Intégration avec des systèmes tiers',
            'keywords' => ['integration', 'integrer', 'erp', 'crm', 'synchronisation', 'synchroniser', 'logiciel existant', 'systeme existant'],
            'hours' => 32, 'complexity' => 'high', 'integration' => true,
        ],
        'mobile_app' => [
            'label' => 'Application mobile (Android / iOS)',
            'keywords' => ['application mobile', 'app mobile', 'android', 'ios', 'flutter', 'react native', 'iphone'],
            'hours' => 80, 'complexity' => 'high',
        ],
        'offline' => [
            'label' => 'Mode hors ligne et synchronisation',
            'keywords' => ['hors ligne', 'offline', 'pwa', 'sans connexion', 'sans internet'],
            'hours' => 34, 'complexity' => 'very_high',
        ],
        'ai_feature' => [
            'label' => 'Fonction d\'intelligence artificielle',
            'keywords' => ['intelligence artificielle', 'chatbot', 'recommandation', 'machine learning', 'reconnaissance'],
            'hours' => 40, 'complexity' => 'very_high',
        ],
        'reviews' => [
            'label' => 'Avis et notation',
            'keywords' => ['avis', 'notation', 'commentaires', 'temoignages', 'evaluations'],
            'hours' => 10, 'complexity' => 'low',
        ],
        'loyalty' => [
            'label' => 'Programme de fidélité et promotions',
            'keywords' => ['fidelite', 'points de fidelite', 'codes promo', 'coupons', 'promotions', 'parrainage'],
            'hours' => 16, 'complexity' => 'normal',
        ],
        'newsletter' => [
            'label' => 'Newsletter',
            'keywords' => ['newsletter', 'mailing', 'emailing', 'campagne email'],
            'hours' => 8, 'complexity' => 'low',
        ],
        'seo' => [
            'label' => 'Référencement SEO de base',
            'keywords' => ['seo', 'referencement', 'google analytics', 'analytics'],
            'hours' => 8, 'complexity' => 'low',
        ],
        'security' => [
            'label' => 'Sécurité renforcée (2FA, journalisation)',
            'keywords' => ['double authentification', '2fa', 'securite renforcee', 'journal d\'audit', 'audit', 'rgpd', 'chiffrement'],
            'hours' => 14, 'complexity' => 'high',
        ],
        'elearning' => [
            'label' => 'Cours en ligne et quiz',
            'keywords' => ['cours en ligne', 'e-learning', 'elearning', 'formation en ligne', 'quiz', 'certificat', 'apprenants'],
            'hours' => 44, 'complexity' => 'high',
        ],
        'tasks' => [
            'label' => 'Gestion de tâches et suivi de projets',
            'keywords' => ['gestion de taches', 'suivi de projet', 'taches', 'kanban', 'gestion de projet'],
            'hours' => 28, 'complexity' => 'normal',
        ],
        'hr' => [
            'label' => 'Gestion des employés (RH, paie)',
            'keywords' => ['employes', 'ressources humaines', 'paie', 'conges', 'pointage', 'salaries'],
            'hours' => 34, 'complexity' => 'high',
        ],
        'directory' => [
            'label' => 'Annuaire et fiches détaillées',
            'keywords' => ['annuaire', 'repertoire', 'listing'],
            'hours' => 16, 'complexity' => 'normal',
        ],
        'migration' => [
            'label' => 'Migration depuis un système existant',
            'keywords' => ['migration', 'migrer', 'refonte', 'reprise de l\'existant', 'ancien site', 'ancien systeme'],
            'hours' => 24, 'complexity' => 'high',
        ],
    ],

    /*
    | Prestations transverses ajoutées automatiquement, calculées en pourcentage
    | des heures de développement détectées.
    */
    'overhead' => [
        'design' => ['label' => 'Conception UX/UI et maquettes', 'percent' => 0.12, 'min_hours' => 6, 'complexity' => 'normal'],
        'testing' => ['label' => 'Tests et recette', 'percent' => 0.15, 'min_hours' => 6, 'complexity' => 'normal'],
        'deployment' => ['label' => 'Mise en production et formation', 'percent' => 0.06, 'min_hours' => 6, 'complexity' => 'low'],
        'management' => ['label' => 'Gestion de projet et réunions', 'percent' => 0.08, 'min_hours' => 4, 'complexity' => 'low'],
    ],

    /*
    | Types de projet : mots-clés de détection, et fonctionnalités de base
    | proposées quand la description ne les mentionne pas.
    */
    'project_types' => [
        'site_vitrine' => [
            'label' => 'Site vitrine',
            'keywords' => ['site vitrine', 'site web', 'site internet', 'presentation', 'landing', 'portfolio', 'site institutionnel'],
            'baseline' => ['pages', 'contact', 'seo'],
        ],
        'e_commerce' => [
            'label' => 'Boutique en ligne',
            'keywords' => ['e-commerce', 'ecommerce', 'boutique en ligne', 'vente en ligne', 'panier', 'boutique'],
            'baseline' => ['catalog', 'cart', 'auth', 'admin', 'notifications'],
        ],
        'mobile' => [
            'label' => 'Application mobile',
            'keywords' => ['application mobile', 'app mobile', 'android', 'ios', 'flutter', 'react native'],
            'baseline' => ['auth', 'notifications', 'api'],
        ],
        'saas' => [
            'label' => 'Plateforme SaaS',
            'keywords' => ['saas', 'plateforme', 'abonnement', 'multi-tenant', 'logiciel en ligne'],
            'baseline' => ['auth', 'roles', 'dashboard', 'admin', 'subscription'],
        ],
        'gestion' => [
            'label' => 'Application de gestion',
            'keywords' => ['gestion', 'erp', 'logiciel de gestion', 'back-office', 'suivi', 'application metier'],
            'baseline' => ['auth', 'roles', 'dashboard', 'export'],
        ],
        'api' => [
            'label' => 'API / service technique',
            'keywords' => ['api', 'webservice', 'microservice', 'connecteur'],
            'baseline' => ['api', 'auth', 'security'],
        ],
        'reservation' => [
            'label' => 'Plateforme de réservation',
            'keywords' => ['reservation', 'rendez-vous', 'booking', 'prise de rendez-vous'],
            'baseline' => ['booking', 'auth', 'notifications', 'admin'],
        ],
        'elearning' => [
            'label' => 'Plateforme de formation',
            'keywords' => ['e-learning', 'elearning', 'formation en ligne', 'cours en ligne'],
            'baseline' => ['elearning', 'auth', 'dashboard', 'admin'],
        ],
    ],

    /*
    | Mots qui modulent l'effort d'une fonctionnalité, cherchés dans la phrase
    | où elle est mentionnée.
    */
    'modifiers' => [
        'simplify' => ['simple', 'basique', 'minimal', 'minimaliste', 'sommaire', 'standard', 'classique'],
        'complexify' => ['avance', 'avancee', 'complexe', 'sur mesure', 'personnalise', 'personnalisee', 'sophistique', 'complet', 'complete', 'poussee', 'detaille'],
        'simplify_factor' => 0.75,
        'complexify_factor' => 1.35,
    ],

    // Mots qui augmentent le risque global du projet.
    'risk_words' => [
        'urgent', 'urgence', 'rapidement', 'au plus vite', 'deadline serree', 'migration', 'existant', 'legacy',
        'refonte', 'sensible', 'confidentiel', 'conformite', 'reglementation', 'plusieurs pays', 'international',
    ],

    // Coûts externes typiques, en euros. 'when' = clés de fonctionnalités ou de types qui les déclenchent.
    'external_costs' => [
        ['name' => 'Hébergement serveur', 'amount' => 12, 'frequency' => 'monthly', 'when' => ['*']],
        ['name' => 'Nom de domaine', 'amount' => 15, 'frequency' => 'yearly', 'when' => ['*']],
        ['name' => 'Certificat SSL et sauvegardes', 'amount' => 5, 'frequency' => 'monthly', 'when' => ['catalog', 'cart', 'auth', 'api']],
        ['name' => 'Passerelle SMS', 'amount' => 10, 'frequency' => 'monthly', 'when' => ['sms']],
        ['name' => 'Services de cartographie', 'amount' => 20, 'frequency' => 'monthly', 'when' => ['geoloc']],
        ['name' => 'Frais de publication sur les stores', 'amount' => 120, 'frequency' => 'yearly', 'when' => ['mobile_app', 'type:mobile']],
        ['name' => 'Service d\'envoi d\'emails', 'amount' => 8, 'frequency' => 'monthly', 'when' => ['newsletter', 'notifications']],
        ['name' => 'Stockage de fichiers et médias', 'amount' => 6, 'frequency' => 'monthly', 'when' => ['gallery', 'upload', 'elearning']],
        ['name' => 'Licence ou intégration paiement (frais de mise en service)', 'amount' => 40, 'frequency' => 'one_time', 'when' => ['payment_card', 'mobile_money', 'subscription']],
    ],
];
