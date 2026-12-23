# Yenimibo for Teme

Receives the articles you write in [Yenimibo](https://yenimibo.com) and keeps them up to date on your Teme site.

## What it does

- Adds an article with its title, address, category, author, featured image, description, focus keyword and language, as a draft, in review or published. Teme turns it into its own blocks.
- Updates the same article when you send it again. A published article stays live: sent as a draft, the changes wait until someone publishes them.
- Links the language versions of one article.
- Keeps the focus keyword on a **Yenimibo** tab in Search and social, where you can change it.

It keeps no data of its own beyond that field, and it never contacts another service: Yenimibo calls your site, not the other way round.

## Set it up

1. Install and enable **Yenimibo** under **Plugins**.
2. Under **Settings › Management API**, turn the API on and create a token. Choose the person articles are sent as: Yenimibo can do only what that person may do.
3. Give the token **Read the site**, **Upload media** and **Run plugin tools**.
4. In Yenimibo, open **Sites**, choose **Teme**, and enter your site's address and the token.

## What it asks for

| Permission | Why |
|---|---|
| Read posts and pages, drafts included | To find the article sent before, so it can be updated |
| Create and change content | To add and update articles, for the token's person |
| Offer tools | The four tools Yenimibo calls: check the connection, find an article, save an article, link language versions |

## Not yet

- Sending an article again doesn't change its categories and tags. Teme would remove the tags when only the category is given ([temecms/teme#1305](https://github.com/temecms/teme/issues/1305)).
- Yenimibo can't show your site's own languages, because Teme has no way to list them for a plugin ([temecms/teme#1214](https://github.com/temecms/teme/issues/1214)). Sending in a language your site has works.
- The focus keyword isn't copied to Teme SEO's Target keyword: a plugin can write only its own fields.

## Requirements

Teme 1.17 or later, or 2.x. PHP 8.4.

## Licence

GPL-2.0-or-later.
