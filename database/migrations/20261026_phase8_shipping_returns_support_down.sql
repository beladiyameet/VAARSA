-- Rollback Migration: 20261026_phase8_shipping_returns_support_down.sql
-- Phase 8 & 9: Dynamic Shipping Rates, Customer Returns & WhatsApp Support

DROP TABLE IF EXISTS `order_returns`;

DELETE FROM `site_content` WHERE `content_key` IN (
    'shipping_free_threshold',
    'shipping_standard_fee',
    'shipping_enabled',
    'home_whatsapp_number',
    'home_whatsapp_enabled',
    'home_whatsapp_message'
);
