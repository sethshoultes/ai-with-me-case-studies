=== AI With Me Case Studies ===
Contributors: sethshoultes
Tags: ai, case study, video, blog, mcp
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Requires Plugins: ai-with-me
Stable tag: 0.6.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lets AI apps draft video case-study blog posts in one template.

== Description ==

Case Studies is an add-on for AI With Me. It lets an AI app you connect draft a blog post in one template: a video case study titled with the customer's question, told as Problem, Solution and Result.

The add-on writes drafts only. It never publishes a post.

**YouTube**

A page with a case study loads nothing from YouTube until a visitor clicks play. When you save a case study with a YouTube video and choose no picture, your site copies the video's picture from YouTube (i.ytimg.com) to your Media Library, once, and shows that. YouTube gets the video's id and, as with any web request, sees your server's address. Choose a picture yourself and nothing is copied.

== Changelog ==

= 0.6.0 =
* A YouTube video with no chosen picture shows the video's own picture instead of a blank box. Your site copies it from YouTube to your Media Library when you save the case study. Case studies you already have get theirs the next time you save them.
* YouTube videos play on sites that showed "Error 153" instead.
* In the cards layout, a card widens where it is, with a slow fade. The other cards narrow and no longer change places, and the page below no longer jumps.
* Wide pictures are sharp on cards.
* Someone using a screen reader hears which case study each play button belongs to.

= 0.5.1 =
* Someone using a keyboard can see when a video is selected.
* A case study's main photo no longer shows thin dark slivers at its round corners.
* On a card, a theme's own space above headings no longer widens the gap between the place and the title.

= 0.5.0 =
* A case study can have up to 6 photos, with a video or without one. It needs a video or at least one photo.
* A case study can say what kind of job it was, such as "Spring repair". It shows beside the place.
* The editor has a plain form for a case study, with a preview of its card and its page before you publish.
* "Add case study", under Posts in the admin menu, opens a new post with the form ready.
* AI apps can add photos and the job type when they draft or change a case study.
* Pictures fill their frames, and lists line up with the text, in themes that set their own rules for images and lists.

= 0.4.1 =
* The plugin names its author, Seth Shoultes, so WordPress's Plugins screen shows who made it.

= 0.4.0 =
* The cards layout is one row: the open case study wide on the left, and the other two as narrow columns on the right, each showing its video's cover with the title under it.
* Clicking a column, or resting the mouse on it for a moment, moves it into the wide spot, and the one that was open takes its column. The row keeps the same height whichever case study is open.
* A video plays only in the open case study: pressing play on a column opens it first.
* On a phone, or wherever the list is narrow, the case studies stack: the first is open, and tapping another opens it and closes the one that was open.
* The videos line up on the row's middle line. The open case study's video is larger, and a column's title breaks only between words.
* A column shows the site's accent colour and a light shadow when the mouse rests on it or the keyboard reaches it. A theme can set that colour with --aiwm-cs-accent.
* A list filtered to one place no longer repeats the place's name on each card.
* With reduced motion turned on, the columns change width without animating.
* A block given the class aiwm-cs-review-note shows only on a site that turns review notes on with define( 'AIWM_CS_REVIEW_NOTES', true ); in wp-config.php. It is hidden everywhere else.

= 0.3.0 =
* The cards layout shows at most three case studies. The first shows open, with its video and Problem, Solution and Result, and the other two sit beside it (below it on a phone).
* Clicking or tapping one of the other two opens it in the same place, with no new page; with a mouse, resting on it does too. Enter or Space opens it from the keyboard.
* Only the open card's video plays: opening another card stops the one that was playing.

= 0.2.2 =
* With the keyboard, a job card that is cut off at the edge of its row scrolls fully into view when it takes focus, and the row stays still when focus moves on to Previous and Next.
* A focused card's outline shows in full.

= 0.2.1 =
* Case studies now gets its updates through AI With Me, like the other add-ons. A site on 0.1.0 or 0.2.0 installs 0.2.1 once by hand; after that, updates arrive on their own.
* On a classic theme, a related job opens as a normal page, so the theme's own title, date and links always match the job on screen.
* Locations no longer have public archive pages. They still choose which jobs the list shows and which come first in Related jobs.
* Town labels line up across cards, and a row cut off at the edge fades out.

= 0.2.0 =
* A list block of case-study cards, a single view with related jobs, and related jobs that open in place.
* A draft's location stays private until it is published.

= 0.1.0 =
* First version.
