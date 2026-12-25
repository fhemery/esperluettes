# Wrap skill squashes even though the Takt mission says not to — request

*Improvement filed by Takt while working on `statistics-profile`.*

## Seen

The Takt wrap mission says "Do not squash" (factory.json:48,77), and task-wrapper.md says "Told not to squash… stop after the gate". The wrapper still followed wrap-task §7, which says to squash unconditionally and which task-wrapper.md calls authoritative. It tried `pnpm run squash-branch`, auto mode refused it, and the step came back blocked. The answer then asked for the squash. The documented contract and what the manager wants contradict each other.

## Where

.agents/skills/wrap-task/SKILL.md §7, and the wrap missions in factory.json

## Expected

Pick one rule. If Takt squashes, or the squash is not wanted: §7 opens with 'when told not to squash, run the gate, leave the paperwork uncommitted and give the commit message' (the clause is now only in the agent file). If the squash is wanted under Takt: drop 'Do not squash' from the missions and allow `pnpm run squash-branch` in the auto-mode rules, or let a Takt step run it. Either way, a Takt wrap stops being blocked on every unit.
