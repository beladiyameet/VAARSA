-- Migration: 20261026_site_content_cms_up.sql
-- Creates site_content table for Admin Content Management System (CMS).
-- Allows administrators to directly edit storefront content on Home, About, and Contact pages.

CREATE TABLE IF NOT EXISTS `site_content` (
  `content_key` varchar(100) NOT NULL,
  `content_value` mediumtext NOT NULL,
  `section_group` varchar(50) NOT NULL DEFAULT 'general',
  `label` varchar(150) NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`content_key`),
  KEY `idx_site_content_section` (`section_group`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `site_content` (`content_key`, `content_value`, `section_group`, `label`) VALUES
('home_announcement_enabled', '1', 'home', 'Announcement Bar Enabled (1=Yes, 0=No)'),
('home_announcement_text', 'Pure & Certified Organic Harvest · Fresh seasonal arrivals now available · Free eco-friendly delivery', 'home', 'Top Announcement Bar Text'),
('home_announcement_link', 'shopping.php', 'home', 'Top Announcement Bar Link URL'),
('home_hero_eyebrow', 'Goodness, grown naturally', 'home', 'Home Hero Eyebrow'),
('home_hero_heading', 'Good food starts with good choices.', 'home', 'Home Hero Main Heading'),
('home_hero_subtitle', 'Everyday organic essentials, chosen with care and delivered to your door.', 'home', 'Home Hero Subtitle'),
('home_hero_note', 'Thoughtfully sourced. Made for better living.', 'home', 'Home Hero Bottom Note'),
('home_hero_button_text', 'Explore the collection', 'home', 'Home Hero Button Text'),
('home_products_eyebrow', 'From our pantry to yours', 'home', 'Home Products Section Eyebrow'),
('home_products_heading', 'Shop our favourites', 'home', 'Home Products Section Title'),
('home_products_subtitle', 'Simple ingredients and feel-good staples for your everyday table.', 'home', 'Home Products Section Subtitle'),
('about_hero_eyebrow', 'Vaarsa · Roots of trust', 'about', 'About Page Eyebrow'),
('about_hero_heading', 'Goodness that begins at the roots.', 'about', 'About Page Hero Heading'),
('about_hero_subtitle', 'Thoughtfully sourced organic essentials, with care in every choice and goodness for your everyday table.', 'about', 'About Page Hero Subtitle'),
('about_range_eyebrow', 'Selected with care', 'about', 'About Range Eyebrow'),
('about_range_heading', 'A thoughtful range for everyday living.', 'about', 'About Range Heading'),
('about_range_subtitle', 'Explore the wholesome essentials Vaarsa brings together for your home.', 'about', 'About Range Subtitle'),
('contact_hero_badge', 'Dedicated Customer Care', 'contact', 'Contact Hero Badge'),
('contact_hero_heading', 'We Would Love to Hear from You', 'contact', 'Contact Hero Heading'),
('contact_hero_subtitle', 'Have questions about your order, our organic harvesting process, or need wholesale assistance? Send us a message and our support team will reach out promptly.', 'contact', 'Contact Hero Subtitle'),
('contact_email', 'support@vaarsa.com', 'contact', 'Customer Support Email'),
('contact_phone', '+91 9687799500', 'contact', 'Customer Support Phone / WhatsApp'),
('contact_address', '44, Avadh Viceroy, Near D-Mart, Sarthana Jakat Naka, Surat, Gujarat 395006', 'contact', 'Physical Store / Office Address'),
('contact_hours', 'Monday – Saturday: 9:00 AM – 7:00 PM IST', 'contact', 'Operating Business Hours'),
('contact_response_time', 'Average response time: < 4 hours', 'contact', 'Response Time Guarantee')
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`);
