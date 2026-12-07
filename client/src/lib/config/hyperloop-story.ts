import * as m from "#lib/locales/messages.js";

/**
 * The author's Terminal Stories, offered at every ending for more stories.
 *
 * @author Claude
 */
export const TERMINAL_STORIES = {
    name: "Terminal Stories",
    url: "https://pages.florian-dev.fr/floriantrayon/Terminal-Stories/"
};

/**
 * Identifier of a scene of the hidden story.
 *
 * @author Claude
 */
export type HyperloopSceneId = "boot" | "broadcast" | "raven" | "lesson" | "word" | "nevermore" | "replay";

/**
 * Where a choice leads: another scene, back to the boot with one more iteration ("loop"), a fresh start from the first
 * iteration ("restart") or out of the terminal ("close").
 *
 * @author Claude
 */
export type HyperloopTarget = HyperloopSceneId | "loop" | "restart" | "close";

/**
 * One scene of the story: the lines the terminal types, the line it adds once the armour has already woken up,
 * the choices offered at the end, and the kind of ending when the scene closes the story.
 *
 * @author Claude
 */
type HyperloopScene = {
    lines: ( () => string )[];
    echo?: () => string;
    choices: { label: () => string; next: HyperloopTarget }[];
    ending?: "good" | "bad";
};

/**
 * The hidden story, a sequel to "L'héritage", an ending of "Le dernier espoir" from the author's Terminal Stories:
 * a century after Captain Howard and Sergeant Yoneda carved the Founder's warning on a wall facing the ocean, a raven
 * pecks Howard's armour awake. Each time its battery runs out, the armour sleeps until the raven wakes it again.
 * Broadcasting the whole warning reaches no one; a raven carries a single word, and "Nevermore" becomes the shortest
 * link that ever lasted a century.
 *
 * @author Claude
 */
export const HYPERLOOP_SCENES: Record<HyperloopSceneId, HyperloopScene> = {
    boot: {
        lines: [ m.hyperloop_boot_beep, m.hyperloop_boot_battery, m.hyperloop_boot_raven ],
        echo: m.hyperloop_boot_echo,
        choices: [
            { label: m.hyperloop_boot_broadcast, next: "broadcast" },
            { label: m.hyperloop_boot_watch, next: "raven" }
        ]
    },
    broadcast: {
        lines: [ m.hyperloop_broadcast_send, m.hyperloop_broadcast_silence ],
        choices: [
            { label: m.hyperloop_sleep, next: "loop" },
            { label: m.hyperloop_broadcast_replay, next: "replay" }
        ]
    },
    raven: {
        lines: [ m.hyperloop_raven_wall, m.hyperloop_raven_memory ],
        choices: [
            { label: m.hyperloop_raven_sentence, next: "lesson" },
            { label: m.hyperloop_raven_word, next: "word" }
        ]
    },
    lesson: {
        lines: [ m.hyperloop_lesson_repeat, m.hyperloop_lesson_battery ],
        choices: [ { label: m.hyperloop_sleep, next: "loop" } ]
    },
    word: {
        lines: [ m.hyperloop_word_size, m.hyperloop_word_choice ],
        choices: [ { label: m.hyperloop_word_teach, next: "nevermore" } ]
    },
    nevermore: {
        lines: [
            m.hyperloop_nevermore_spring,
            m.hyperloop_nevermore_tokyo,
            m.hyperloop_nevermore_link,
            m.hyperloop_nevermore_end
        ],
        choices: [
            { label: m.hyperloop_restart, next: "restart" },
            { label: m.hyperloop_quit, next: "close" }
        ],
        ending: "good"
    },
    replay: {
        lines: [ m.hyperloop_replay_log, m.hyperloop_replay_ravens, m.hyperloop_replay_end ],
        choices: [
            { label: m.hyperloop_restart, next: "restart" },
            { label: m.hyperloop_quit, next: "close" }
        ],
        ending: "bad"
    }
};
