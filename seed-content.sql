-- Sacred Journey Bible App: sample seed content.
-- These three rows are SAMPLE items only, so the API and admin panel can be
-- tested end to end. Replace them with real content in the admin panel and
-- delete the samples before launch. Text here is original; scripture is
-- given as a reference string only, with no quoted verse text.

SET NAMES utf8mb4;

INSERT INTO content_items
    (kind, slug, category, language, title, body, reference, image_url, sort_order, published)
VALUES
    (
        'daily_bread',
        'sample-daily-bread',
        'sample',
        'en',
        'Sample Daily Bread: Begin the Day with God',
        'SAMPLE ITEM: This is placeholder text for testing. Replace it in the admin panel with the real daily devotional. A simple way to start the day is to read the reference below slowly, thank God for one specific thing, and ask Him to guide one decision you will make today.',
        'Psalm 5:3',
        NULL,
        1,
        1
    ),
    (
        'article',
        'sample-article',
        'sample',
        'en',
        'Sample Article: How to Read the Bible Every Day',
        'SAMPLE ITEM: This is placeholder text for testing. Replace it in the admin panel with a real article. A steady daily habit matters more than a long session once in a while: pick a fixed time, read a short passage, write one line about what it says, and pray about that one line before you move on with your day.',
        'Joshua 1:8',
        NULL,
        1,
        1
    ),
    (
        'quiz',
        'sample-quiz',
        'sample',
        'en',
        'Sample Quiz: Who Built the Ark?',
        'SAMPLE ITEM: This is placeholder text for testing. Question: Who built the ark before the flood? Options: A) Moses, B) Noah, C) Abraham, D) David. Correct answer: B) Noah. Replace this sample with a real quiz in the admin panel.',
        'Genesis 6:14',
        NULL,
        1,
        1
    )
ON DUPLICATE KEY UPDATE
    kind = VALUES(kind),
    category = VALUES(category),
    language = VALUES(language),
    title = VALUES(title),
    body = VALUES(body),
    reference = VALUES(reference),
    sort_order = VALUES(sort_order),
    published = VALUES(published);
