# AI With Me Case Studies

An add-on for [AI With Me](https://ai-with-me.com). It lets an AI app connected to a WordPress site draft a blog post in one template: a video case study with the problem, the work done and the outcome. The add-on writes drafts only; publishing stays with AI With Me and the person.

It adds the "Video case study" block (a click-to-load video and the job's parts, with a plain fallback for when the add-on is off) and two tools, case-study-draft and case-study-update, under the "Case studies" feature, which an administrator switches on in AI With Me. Every draft is recorded under More and can be undone.

Development: `composer install`, `npm ci`, `npx wp-env start`, then `composer test`, `node --test tests/js/fallback.test.js` and `composer cs`.

License: GPL-2.0-or-later.
