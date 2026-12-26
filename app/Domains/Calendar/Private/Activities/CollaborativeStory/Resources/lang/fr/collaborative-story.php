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

        'garden_undefined' => 'Compte officiel du Jardin non défini. Demandez la création à un admin',
        'garden_missing' => 'Le compte officiel du Jardin est désactivé ou n\'existe plus. Prévenez un admin.',

        'base_story_label' => 'Histoire de base',
        'base_story_none' => 'Aucune histoire',
        'base_story_hint' => 'Facultative : une histoire du compte « Le Jardin », ou une histoire dont vous êtes le seul auteur.',
        'source_garden' => '« Le Jardin » (:name)',
        'source_garden_plain' => '« Le Jardin »',
        'source_own' => 'Une de mes histoires',
        'base_story_garden_label' => 'Histoire du compte « Le Jardin »',
        'base_story_own_label' => 'Une de mes histoires',
        'base_story_deleted_option' => 'Histoire supprimée',
        'base_story_private' => 'Cette histoire est privée : les participants ne pourront pas la lire.',
        'participants_title' => 'Inscrits',
        'participants_empty' => 'Personne ne s\'est encore inscrit.',
        'participants_count' => ':count inscrit·e(s)',
        'base_story_locked_title' => 'Histoire de base',
        'base_story_shared_warning' => 'Cette histoire est aussi utilisée par l\'activité « :name ». Le planning ne pourra pas être enregistré tant que les deux activités la partagent.',
        'base_story_deleted' => 'L\'histoire de base a été supprimée. Choisissez-en une autre ou videz le champ.',
    ],

    'planning' => [
        'status' => [
            'published' => 'Publié',
            'withdrawn' => 'Dépublié',
            'late' => 'En retard',
            'upcoming' => 'À venir',
            'written' => 'Écrit',
            'writing' => 'En cours d\'écriture',
        ],
        'error' => [
            'story_shared' => 'L\'histoire est aussi utilisée par l\'activité « :name » : le planning ne peut pas être enregistré tant que les deux activités la partagent.',
            'finished' => 'L\'activité est terminée : son planning ne peut plus être modifié.',
            'too_many' => 'Un planning compte au plus :max chapitres.',
            'date_required' => 'Indiquez une date et une heure.',
            'outside_period' => 'Cette date doit être dans la période d\'activité.',
            'in_the_past' => 'Cette date doit être dans le futur.',
            'publishes_before_deadline' => 'La publication ne peut pas précéder la fin d\'écriture.',
            'deadline_before_previous' => 'La fin d\'écriture doit suivre la publication du chapitre précédent.',
            'not_participant' => 'Seuls les inscrits peuvent être plumes d\'un chapitre.',
            'new_plume_needs_new_date' => 'Pour ajouter une plume, déplacez aussi la date de publication, déjà passée.',
        ],
    ],

    'validation' => [
        'story_shared' => 'Cette histoire est déjà utilisée par l\'activité « :name ».',
        'base_story_locked' => 'Des chapitres ont déjà été écrits pour cette histoire : elle ne peut plus être changée.',
        'reopen_story_shared' => 'Cette activité ne peut pas être rouverte : son histoire est déjà utilisée par l\'activité « :name ».',
        'end_before_publication' => 'Cette date précède la publication d\'un chapitre prévu : modifiez d\'abord le planning.',
        'start_after_deadline' => 'Cette date suit la fin d\'écriture d\'un chapitre prévu : modifiez d\'abord le planning.',
        'availability_required' => 'Indiquez vos disponibilités.',
        'availability_max' => 'Vos disponibilités ne peuvent pas dépasser 1000 caractères.',
        'garden_undefined' => 'Compte officiel du Jardin non défini. Demandez la création à un admin',
        'base_story_not_garden' => 'Choisissez une histoire du compte « Le Jardin ».',
        'base_story_not_own' => 'Choisissez une histoire dont vous êtes le seul auteur.',
        'story_source_required' => 'Indiquez si l\'histoire vient du compte « Le Jardin » ou de vos histoires.',
        'registration_ends_before_preview_start' => 'La fin des inscriptions ne peut pas précéder l\'ouverture de l\'activité.',
        'registration_ends_after_activity_end' => 'La fin des inscriptions ne peut pas dépasser la fin de l\'activité.',
    ],
];
