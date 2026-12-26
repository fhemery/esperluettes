/**
 * The seeded world, mirrored in TypeScript.
 *
 * Every value here is written by a domain's `E2e*Seeder` and rebuilt from
 * scratch before each run — keep the two sides in step:
 *
 *   app/Domains/Auth/Database/Seeders/E2eAccountsSeeder.php
 *   app/Domains/Story/Database/Seeders/E2eStorySeeder.php
 *   app/Domains/Comment/Database/Seeders/E2eCommentsSeeder.php
 *   app/Domains/News/Database/Seeders/E2eNewsSeeder.php
 *   app/Domains/Calendar/Database/Seeders/E2eCalendarSeeder.php
 *   app/Domains/Calendar/Database/Seeders/E2eSecretGiftSeeder.php
 *   app/Domains/Calendar/Database/Seeders/E2eCollaborativeStorySeeder.php
 *   app/Domains/Statistics/Database/Seeders/E2eStatisticsSeeder.php
 *
 * Specs must read fixtures from here rather than hard-coding slugs, so that a
 * change to a seeder breaks compilation instead of a selector three files away.
 */

export type RoleName = 'admin' | 'tech_admin' | 'moderator' | 'author' | 'confirmed' | 'user';

export interface Account {
  readonly email: string;
  readonly password: string;
  readonly displayName: string;
  readonly profileSlug: string;
}

const password = 'password';

export const ACCOUNTS: Record<RoleName, Account> = {
  admin: { email: 'admin@e2e.test', password, displayName: 'E2E Admin', profileSlug: 'e2e-admin' },
  tech_admin: {
    email: 'tech-admin@e2e.test',
    password,
    displayName: 'E2E Tech-admin',
    profileSlug: 'e2e-tech-admin',
  },
  moderator: { email: 'moderator@e2e.test', password, displayName: 'E2E Moderator', profileSlug: 'e2e-moderator' },
  author: { email: 'author@e2e.test', password, displayName: 'E2E Author', profileSlug: 'e2e-author' },
  confirmed: { email: 'confirmed@e2e.test', password, displayName: 'E2E Confirmed', profileSlug: 'e2e-confirmed' },
  user: { email: 'user@e2e.test', password, displayName: 'E2E User', profileSlug: 'e2e-user' },
};

export const ROLES = Object.keys(ACCOUNTS) as RoleName[];

/**
 * A non-confirmed account old enough, and with root comments on enough
 * distinct chapters (seeded by `E2eCommentsSeeder` on chapters 3–7), to
 * request promotion. Not a
 * role fixture: auth.setup never logs it in, a spec that needs it does. Each
 * run can submit only one promotion request with it.
 */
export const PROMOTABLE: Account = {
  email: 'promotable@e2e.test',
  password,
  displayName: 'E2E Promotable',
  profileSlug: 'e2e-promotable',
};

/**
 * Stories and chapters are addressed by slug-with-id ('mon-histoire-1'); the
 * app 301s any other spelling to that exact string.
 */
export const STORY = {
  slug: 'histoire-e2e-1',
  title: 'Histoire E2E',
  publishedChapter: { slug: 'chapitre-publie-1', title: 'Chapitre publié' },
  draftChapter: { slug: 'chapitre-brouillon-2', title: 'Chapitre brouillon' },
  /** Simple mode, six paragraphs — the typography reference. Never mutated. */
  simpleChapter: { slug: 'chapitre-simple-3', title: 'Chapitre simple' },
  /** The same six paragraphs, split 2/2/2 across three text blocks. Never mutated. */
  advancedChapter: { slug: 'chapitre-avance-4', title: 'Chapitre avancé' },
  /**
   * Content used only for the no-op-conversion word-count check. Its comment
   * thread belongs to the annotations spec: `confirmed` posts its root there.
   */
  countedChapter: { slug: 'chapitre-compte-5', title: 'Chapitre compté' },
  /**
   * Advanced: inline formatting, then a raw lazily-loaded image with a caption, then prose.
   * Its comment thread belongs to the core `chapter-annotation-round-trip` spec:
   * `confirmed` posts its root there.
   */
  illustratedChapter: {
    slug: 'chapitre-illustre-7',
    title: 'Chapitre illustré',
    caption: "Légende de l'illustration E2E",
  },
} as const;

/**
 * Story 2: co-authored by `author` and `confirmed`, beta-read by `moderator` —
 * the only way to prove that a collaborator who is not an author sees nothing
 * of the author view.
 */
export const COAUTHORED_STORY = {
  slug: 'histoire-coecrite-2',
  title: 'Histoire coécrite E2E',
  /** Two paragraphs; the second (`E2eStorySeeder::LONG_PARAGRAPH`) is over 500 characters. */
  chapter: { slug: 'chapitre-coecrit-6', title: 'Chapitre coécrit' },
} as const;

/**
 * Story 6 and its in-chapter annotations: `E2eStorySeeder` (story, written by
 * `author`, co-written by `tech_admin`, beta-read by `moderator`) and
 * `E2eCommentsSeeder::seedInChapterAnnotations()` (roots and annotations).
 * `confirmed`'s quote on `ruisseau` comes from `E2eQuotesSeeder`.
 */
export const ANNOTATED = {
  storySlug: 'histoire-annotee-6',
  /** Advanced: two paragraphs, a raw lazily-loaded image, four paragraphs. */
  chapter: { slug: 'chapitre-annote-11', title: 'Chapitre annoté' },
  /** No root comment, no annotation. */
  emptyChapter: { slug: 'chapitre-sans-annotation-12', title: 'Chapitre sans annotation' },
  /** `user`'s root with three annotations; the author answered the first. */
  reviewedChapter: { slug: 'chapitre-a-reviser-13', title: 'Chapitre à réviser' },
  roots: { confirmed: 101, user: 102, anonymised: 103, deactivated: 104, reviewedUser: 105 },
  /** Passages of chapter 11, by who annotated them. */
  confirmed: {
    /** Answered by `author` (and by a deactivated writer, whose reply must not show). */
    fox: 'Le renard roux',
    morning: 'au matin',
    /** Processed: hidden from the author by default, never flagged to `confirmed`. */
    processed: 'depuis la branche la plus haute',
    /** Not in the chapter any more. */
    missing: 'Un passage disparu du chapitre',
    /** Stored text gone, context intact: tinted on its new place. */
    movedTo: 'La boulangère ouvre',
    /** Emptied by a moderator. */
    emptied: "s'éveille et les volets",
    /** Under `confirmed`'s own quote `Le ruisseau chante`. */
    underQuote: 'ruisseau chante sous le pont',
  },
  /** `owl`: a reaction (emoji-only annotation) on a free passage. */
  user: { clearing: 'traverse la clairière', mill: 'le moulin tourne encore', owl: 'Une chouette observe' },
  anonymised: 'Plus loin',
  deactivated: 'Thêta un',
  quote: 'Le ruisseau chante',
  bodies: {
    fox: 'Joli début, le renard.',
    morning: 'Quelle heure exactement ?',
    clearing: 'La clairière est bien décrite.',
    authorReply: 'Merci pour le renard.',
    deactivatedReply: "Réponse d'un compte désactivé.",
    reaction: '❤️',
    /** Reply of `tech_admin`, co-author of story 6, to `user`'s clearing annotation. */
    coauthorReply: 'Précision de la coautrice.',
  },
  /** Chapter 13, `user`'s root. */
  reviewed: {
    answered: 'La première remarque',
    unanswered: 'ce passage précis',
    toDelete: 'sera supprimée bientôt',
    free: 'Une phrase libre',
    answeredBody: 'Première remarque.',
    unansweredBody: 'Deuxième remarque.',
    authorReply: "Réponse de l'autrice.",
  },
  /** What the app shows for a deleted account. */
  anonymisedName: 'Esperluette disparue',
} as const;

/**
 * Reader quotes, written by `app/Domains/Quote/Database/Seeders/E2eQuotesSeeder.php`.
 * The author cannot quote their own story, so these can only come from a seeder.
 */
export const QUOTES = {
  /** Per chapter slug: how many quotes the badge must show. */
  countByChapter: {
    'chapitre-publie-1': 0,
    'chapitre-brouillon-2': 1,
    'chapitre-simple-3': 5,
    'chapitre-coecrit-6': 1,
    'chapitre-illustre-7': 2,
    'chapitre-annote-11': 1,
  },
  /** Quoted twice, by `confirmed` and `admin` — one summary row with a count of 2. */
  sharedPassage: 'La première phrase du premier bloc,',
  /** Overlaps the tail of `sharedPassage`, taking the tint to depth 3. */
  overlappingPassage: 'du premier bloc, assez longue',
  lonePassage: 'à comparer avec la précédente',
  /** Not in the chapter any more: counted, never tinted. */
  stalePassage: "Un passage qui n'existe plus dans ce chapitre",
  /** Spans `<em>` and `<strong>` inside one paragraph. */
  formattedPassage: "de l'italique et du gras",
  /** Below the illustrated chapter's lazily-loaded image. */
  belowImagePassage: "qui suit l'image",
} as const;

/**
 * One root comment on the published chapter, written by
 * `app/Domains/Comment/Database/Seeders/E2eCommentsSeeder.php`.
 */
export const COMMENTS = {
  chapterSlug: STORY.publishedChapter.slug,
  bodyMarker: 'Commentaire E2E pour éditeur',
  rootCommentId: 1,
} as const;

/**
 * News articles, written by `app/Domains/News/Database/Seeders/E2eNewsSeeder.php`.
 * `disposable` is meant to be deleted by a spec; nothing else may rely on it.
 */
export const NEWS = {
  slug: 'actualite-e2e',
  title: 'Actualité E2E',
  draft: { slug: 'actualite-e2e-brouillon', title: 'Actualité E2E brouillon' },
  disposable: { slug: 'actualite-e2e-a-supprimer', title: 'Actualité E2E à supprimer' },
} as const;

/**
 * The five *Concours de citations* activities, written by
 * `app/Domains/Calendar/Database/Seeders/E2eCalendarSeeder.php`.
 *
 * A contest's phase comes from the clock alone, so each phase needs its own
 * activity: there is no way to fast-forward one.
 */
export const CONTESTS = {
  beforeStart: { slug: 'concours-citations-avant' },
  submissions: { slug: 'concours-citations-soumissions' },
  interlude: { slug: 'concours-citations-entre-deux' },
  voting: { slug: 'concours-citations-votes' },
  ended: { slug: 'concours-citations-termine' },
} as const;

export const CONTEST = {
  /** Holds a quote of `confirmed` already — the replace / withdraw path. */
  filledCategory: 'Meilleure ouverture',
  /** Left empty on purpose — the first-submission path. */
  emptyCategory: 'Plus belle métaphore',
  /** The passage `confirmed` has already entered. */
  sittingPassage: 'La première phrase du premier bloc,',
  /** Renamed since the entry was written; the slug still resolves. */
  staleStoryTitle: "Ancien titre de l'histoire",
  /** Deleted since the entry was written; the link must 404, not crash. */
  deadChapterSlug: 'chapitre-supprime-99',
  /** What `Résultats` prints when the submitter no longer resolves. */
  unknownSubmitter: 'Compte supprimé',
  /** Quotes of `confirmed` the picker must list but refuse, with their reason. */
  ineligible: {
    privateStory: { passage: "Un passage tiré d'une histoire privée", reason: 'Histoire privée' },
    excluded: {
      passage: "Un passage tiré d'une histoire hors événements",
      reason: 'Histoire exclue des événements',
    },
  },
  /** `confirmed` owns 200 filler quotes; this one is singled out by the filter. */
  longBookNeedle: 'Passage numéro 137 du carnet',
  longBookSize: 200,
} as const;

/**
 * The ten *Cadeau surprise* activities, written by
 * `app/Domains/Calendar/Database/Seeders/E2eSecretGiftSeeder.php`.
 *
 * Both the activity state and the registration window come from the clock, and
 * the shuffle is one-way, so each combination needs its own activity. They are
 * named for where `confirmed` — the reader the specs drive — stands in them.
 */
export const GIFTS = {
  /** Open, `confirmed` not enrolled: the join form. Never mutated. */
  open: { slug: 'cadeau-surprise-ouvert', name: 'Cadeau surprise — inscriptions ouvertes' },
  /** Open, `confirmed` not enrolled: the one the join → edit → leave journey uses. */
  joinable: { slug: 'cadeau-surprise-rejoindre', name: 'Cadeau surprise — à rejoindre' },
  /** Open, `confirmed` enrolled among four: edit form, leave action, participant list. */
  enrolled: { slug: 'cadeau-surprise-inscrit', name: 'Cadeau surprise — déjà inscrit' },
  /** Open, `confirmed` the only participant: the *alone* line, and a shuffle short of 2. */
  alone: { slug: 'cadeau-surprise-seul', name: 'Cadeau surprise — seul(e) inscrit(e)' },
  /** Still preview, deadline passed: read-only. `confirmed` in, `author` out. */
  closed: { slug: 'cadeau-surprise-closes', name: 'Cadeau surprise — inscriptions closes' },
  /** Still preview and before the deadline, but shuffled: closed early. */
  shuffled: { slug: 'cadeau-surprise-tire', name: 'Cadeau surprise — tirage déjà fait' },
  /** Active and shuffled: `confirmed` gives to `author`. */
  active: { slug: 'cadeau-surprise-actif', name: 'Cadeau surprise — en cours' },
  /** Open, three participants, never shuffled: the one a spec may shuffle. */
  toShuffle: { slug: 'cadeau-surprise-a-tirer', name: 'Cadeau surprise — tirage à lancer' },
  /** Admins only. */
  restricted: { slug: 'cadeau-surprise-reserve', name: 'Cadeau surprise — réservé' },
  /** Ended: `author` gave `confirmed` the fixture sound and image below — the reveal. */
  ended: { slug: 'cadeau-surprise-termine', name: 'Cadeau surprise — terminé' },
} as const;

/**
 * The four *Écriture collaborative* activities, written by
 * `app/Domains/Calendar/Database/Seeders/E2eCollaborativeStorySeeder.php`.
 * `author` is the site's « Le Jardin » account; their public story is the base story.
 */
export const COLLABORATIVE_STORIES = {
  /** Open, `confirmed` not signed up: the join form. */
  open: { slug: 'ecriture-collaborative-ouverte', name: 'Écriture collaborative — inscriptions ouvertes' },
  /** Open, `confirmed` signed up: edit form and withdrawal. */
  joined: { slug: 'ecriture-collaborative-inscrit', name: 'Écriture collaborative — déjà inscrit' },
  /** Deadline passed, `confirmed` signed up: read-only. */
  closed: { slug: 'ecriture-collaborative-close', name: 'Écriture collaborative — inscriptions closes' },
  /** Open, no story attached: « to be announced ». */
  noStory: { slug: 'ecriture-collaborative-sans-histoire', name: 'Écriture collaborative — histoire à annoncer' },
  /** Title of the base story on the first three. */
  baseStoryTitle: 'Histoire E2E',
  confirmedAvailability: 'Plutôt le soir',
  authorAvailability: 'Disponible le week-end',
} as const;

/**
 * Real media files, under `e2e/fixtures/`. The seeder stores `sound` and
 * `image` as the ended gift; specs upload them through the gift form.
 */
export const GIFT_MEDIA = {
  /** 20 s mono mp3. */
  sound: { path: 'e2e/fixtures/gift-sound.mp3', seconds: 20 },
  /** 8 s mono mp3 — tells a replaced sound from the first one by duration. */
  shortSound: { path: 'e2e/fixtures/gift-sound-short.mp3', seconds: 8 },
  /** 320×200 PNG. */
  image: { path: 'e2e/fixtures/gift-image.png', width: 320, height: 200 },
} as const;

export const GIFT = {
  /** `author`'s preferences on `open` — private, so no list and no admin panel may show it. */
  secretPreferences: 'Je collectionne les hérissons en chocolat',
  /** `author`'s preferences on `active`, where `confirmed` is their giver — the one place it shows. */
  recipientPreferences: 'Je collectionne les timbres de dragons',
} as const;

/**
 * Global statistics, written by
 * `app/Domains/Statistics/Database/Seeders/E2eStatisticsSeeder.php` as net daily
 * deltas relative to the current week. Weekly nets, oldest first; the last one
 * is the current week. Index 2 is a week with no row (a zero bar), and
 * `words` / `stories` each drop below zero once. `words` also has a single
 * +`oldWords` point twenty months ago (outside « 12 derniers mois »), on top of
 * the weekly nets.
 */
export const STATISTICS = {
  weeks: 6,
  zeroWeekIndex: 2,
  users: [3, 1, 0, 5, 2, 1],
  stories: [2, 1, 0, -1, 1, 1],
  chapters: [3, 2, 0, 1, 4, 1],
  words: [1200, 800, 0, -300, 500, 150],
  oldWords: 5000,
  comments: [4, 3, 0, 5, 2, 1],
  rootComments: [2, 1, 0, 3, 1, 1],
  quotes: [2, 1, 0, -1, 3, 1],
} as const;

/** Where auth.setup.ts parks each role's cookies. */
export function storageStatePath(role: RoleName): string {
  return `e2e/.auth/${role}.json`;
}

/**
 * Fanarts, written by `app/Domains/Fanart/Database/Seeders/E2eFanartSeeder.php`.
 * Ids follow the seeding order. All sit on the public story 1 and are published;
 * `confirmed` and `tech_admin` are the artists.
 */
export const FANART = {
  storySlug: STORY.slug,
  chapterIds: { published: 1, simple: 3 },
  ids: { work: 1, chapterThree: 2, soundOne: 3, soundThree: 4 },
  titles: { work: 'Fanart oeuvre E2E' },
} as const;
