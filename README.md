# Yenimibo for Teme

Receives the articles you write in [Yenimibo](https://yenimibo.com) and keeps them up to date on your Teme site.

## What it does

- Adds an article with its title, address, category, author, featured image, description, focus keyword and language: as a draft, in review, published, or published for signed-in people only. Teme turns it into its own blocks.
- Updates the same article when you send it again. A published article stays live: sent as a draft, the changes wait until someone publishes them.
- Links the language versions of one article.
- Gives Teme SEO the focus keyword as the article's target keyword, where that plugin is on. A target keyword the article already has is never replaced. Without Teme SEO the keyword stays in Yenimibo.
- Tells Telema which keyword the article was written for, where that plugin is on. The article is linked to it, whatever its headline and address say.

It keeps no data of its own, and it never contacts another service: Yenimibo calls your site, not the other way round.

## Set it up

1. Install and enable **Yenimibo** under **Plugins**.
2. Under **Settings › API tokens** (**Management API** on older versions of Teme), turn the API on and create a token. Choose the person articles are sent as: Yenimibo can do only what that person may do.
3. Give the token **Read the site**, **Upload media** and **Run plugin tools**.
4. In Yenimibo, open **Sites**, choose **Teme**, and enter your site's address and the token.

Your site must be reachable on the public internet.

## What it asks for

| Permission | Why |
|---|---|
| Read posts and pages, drafts included | To find the article sent before, so it can be updated |
| Create and change content | To add and update articles, for the token's person |
| Add categories and tags | To add a category or tag an article names and your site doesn't have yet, where the token's person may |
| Ask Teme SEO to act | To set an article's target keyword, where Teme SEO is on. The plugin works without it |
| Ask Telema to act | To link an article to its keyword, where Telema is on. The plugin works without it |
| Offer tools | The four tools Yenimibo calls: check the connection, find an article, save an article, link language versions |

## Requirements

Teme 2.8 or later (developer kit 1.30). PHP 8.4.

## Licence

GPL-2.0-or-later.
