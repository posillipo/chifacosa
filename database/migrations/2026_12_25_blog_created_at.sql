-- Data e ora di prima creazione dell'articolo. Per gli articoli già pubblicati si usa la data di
-- pubblicazione come punto di partenza; le bozze esistenti partono dalla data della migrazione.
ALTER TABLE blog_posts ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER published_at;
UPDATE blog_posts SET created_at = published_at WHERE published_at IS NOT NULL;
