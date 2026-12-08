-- Starting data (works on MySQL and SQLite). Rates are cents per ft2: 79 = $0.79/ft2.
-- Edit everything later in the admin panel.
INSERT INTO banner_settings (k, v) VALUES
 ('units', 'imperial'), ('currency', '$'),
 ('min_w', '12'), ('max_w', '600'), ('min_h', '12'), ('max_h', '192'),
 ('min_price_cents', '0'), ('upload_max_mb', '50'),
 ('upload_types', 'pdf,jpg,jpeg,png,tif,tiff,ai,eps'), ('product_title', 'Custom Banner');

INSERT INTO banner_materials (id, name, description, rate_cents, sort, active) VALUES
 (1, '13oz. Matte Vinyl Banner', 'Matte scrim vinyl. Indoor and outdoor ready.', 79, 1, 1),
 (2, '18oz. Blockout Vinyl', 'Heavy and fully opaque. Best for double-sided.', 129, 2, 1),
 (3, '9oz. Mesh Vinyl', 'Lets wind through. For fences and scaffolding.', 99, 3, 1),
 (4, 'Polyester Fabric', 'Wrinkle-resistant fabric for indoor events.', 189, 4, 1);

INSERT INTO banner_finishing_groups (id, name, help, advise_area, sort, active) VALUES
 (1, 'Hem', 'Folded and welded edges for strength.', 0, 1, 1),
 (2, 'Pole Pocket', 'Sleeves for hanging the banner on poles.', 0, 2, 1),
 (3, 'Grommet', 'Metal eyelets for ropes or ties. Switch on in the admin when you offer them.', 0, 3, 0),
 (4, '# of Sides', 'Two-sided printing needs an opaque material, so 2 Sides is on 18oz. Blockout only.', 0, 0, 1),
 (5, 'Webbing', 'Strong strap sewn into the edges, with D-rings for tie-downs.', 100, 4, 1);

INSERT INTO banner_finishing_options (id, group_id, label, charge_type, amount_cents, edges, spacing, is_default, sort, active) VALUES
 (1, 1, 'All Sides', 'free', 0, 'all', 0, 1, 1, 1),
 (2, 1, 'Top & Bottom', 'free', 0, 'top_bottom', 0, 0, 2, 1),
 (3, 1, 'No Hem (cut edges)', 'free', 0, 'none', 0, 0, 3, 1),
 (4, 2, 'No Pole Pockets', 'free', 0, 'none', 0, 1, 1, 1),
 (5, 2, '3" Pockets Top & Bottom', 'per_length', 100, 'top_bottom', 0, 0, 2, 1),
 (6, 2, '3" Pocket Top Only', 'per_length', 100, 'top', 0, 0, 3, 1),
 (7, 2, '3" Pockets Left & Right', 'per_length', 100, 'left_right', 0, 0, 4, 1),
 (8, 3, 'No Grommets', 'free', 0, 'none', 0, 1, 1, 1),
 (9, 3, 'Every 2'' All Sides', 'per_piece', 25, 'all', 24, 0, 2, 1),
 (10, 3, 'Every 2'' Top & Bottom', 'per_piece', 25, 'top_bottom', 24, 0, 3, 1),
 (11, 3, '4 Corners', 'per_piece', 25, 'corners', 0, 0, 4, 1),
 (12, 4, '1 Side', 'free', 0, 'none', 0, 1, 1, 1),
 (13, 4, '2 Sides', 'per_area', 40, 'none', 0, 0, 2, 1),
 (14, 5, 'No Webbing', 'free', 0, 'none', 0, 1, 1, 1),
 (15, 5, '1" Webbing All Sides', 'per_length', 75, 'all', 0, 0, 2, 1),
 (16, 5, '1" Webbing Top & Bottom', 'per_length', 75, 'top_bottom', 0, 0, 3, 1);

-- 2 Sides needs an opaque material: limit it to 18oz. Blockout (id 2). Edit in the admin.
UPDATE banner_finishing_options SET only_materials = '2' WHERE id = 13;
