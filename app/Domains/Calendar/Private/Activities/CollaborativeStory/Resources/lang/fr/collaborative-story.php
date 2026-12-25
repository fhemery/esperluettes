<?php

declare(strict_types=1);

return [
    'registration_open_until' => 'Les inscriptions sont ouvertes jusqu\'au :date.',
    'registration_closed' => 'Les inscriptions sont closes.',

    'story' => [
        'title' => 'L\'histoire',
        'to_be_announced' => 'L\'histoire sera annoncée prochainement.',
        'unavailable' => 'Cette histoire n\'est plus disponible.',
    ],

    'enrolment' => [
        'confirmed_only' => 'L\'inscription est réservée aux membres confirmés.',
        'join_title' => 'S\'inscrire',
        'availability_label' => 'Vos disponibilités',
        'availability_hint' => 'Dites-nous quand vous pouvez écrire. Seuls vous et l\'équipe d\'animation les voyez.',
        'join_button' => 'S\'inscrire',
        'save_button' => 'Enregistrer mes disponibilités',
        'leave_button' => 'Me désinscrire',
        'read_only' => 'Les inscriptions sont closes : vos disponibilités ne peuvent plus être modifiées.',
        'leave_confirm_title' => 'Se désinscrire ?',
        'leave_confirm_body' => 'Vos disponibilités seront supprimées.',
        'leave_confirm_cancel' => 'Annuler',
        'leave_confirm_confirm' => 'Me désinscrire',
    ],

    'flash' => [
        'joined' => 'Vous êtes inscrit·e.',
        'saved' => 'Vos disponibilités sont enregistrées.',
        'left' => 'Vous êtes désinscrit·e.',
    ],

    'config' => [
        'section_title' => 'Écriture collaborative',
        'registration_ends_at' => 'Fin des inscriptions',
        'registration_hint' => 'Les inscriptions ouvrent à l\'ouverture de l\'activité et ferment à cette date, au plus tard à la fin de l\'activité.',

        'garden_label' => 'Compte « Le Jardin »',
        'garden_current' => 'Compte désigné : :name',
        'garden_none' => 'Aucun compte désigné.',
        'garden_missing' => 'Le compte désigné est désactivé ou n\'existe plus.',
        'garden_pick_hint' => 'Choisissez un compte pour le désigner ; laissez vide pour garder le compte actuel.',
        'garden_clear' => 'Retirer la désignation',
        'garden_save_hint' => 'Enregistrez l\'activité après avoir changé de compte pour pouvoir choisir l\'une de ses histoires.',

        'base_story_label' => 'Histoire de base',
        'base_story_none' => 'Aucune histoire',
        'base_story_hint' => 'Facultative : une histoire dont vous êtes le seul auteur, ou une histoire du compte « Le Jardin ».',
        'base_story_group_own' => 'Mes histoires',
        'base_story_group_garden' => 'Histoires du compte « Le Jardin »',
        'base_story_deleted_option' => 'Histoire supprimée',
        'base_story_private' => 'Cette histoire est privée : les participants ne pourront pas la lire.',
        'participants_title' => 'Inscrits',
        'participants_empty' => 'Personne ne s\'est encore inscrit.',
        'participants_count' => ':count inscrit·e(s)',
        'base_story_deleted' => 'L\'histoire de base a été supprimée. Choisissez-en une autre ou videz le champ.',
    ],

    'validation' => [
        'availability_required' => 'Indiquez vos disponibilités.',
        'availability_max' => 'Vos disponibilités ne peuvent pas dépasser 1000 caractères.',
        'garden_too_many' => 'Un seul compte peut être désigné « Le Jardin ».',
        'garden_not_allowed' => 'Seuls les administrateurs peuvent désigner le compte « Le Jardin ».',
        'garden_unknown' => 'Ce compte n\'existe pas ou est désactivé.',
        'base_story_not_allowed' => 'Choisissez une histoire dont vous êtes le seul auteur, ou une histoire du compte « Le Jardin ».',
        'base_story_depends_on_garden' => 'L\'histoire de base appartient au compte « Le Jardin » actuel : choisissez d\'abord une autre histoire.',
        'registration_ends_before_preview_start' => 'La fin des inscriptions ne peut pas précéder l\'ouverture de l\'activité.',
        'registration_ends_after_activity_end' => 'La fin des inscriptions ne peut pas dépasser la fin de l\'activité.',
    ],
];
