UPDATE product
SET name = REPLACE(REPLACE(REPLACE(name, 'Prakrishi', 'Vaarsa'), 'prakrishi', 'Vaarsa'), 'PRAKRISHI', 'VAARSA')
WHERE name LIKE '%Prakrishi%';

UPDATE product_2
SET name = REPLACE(REPLACE(REPLACE(name, 'Prakrishi', 'Vaarsa'), 'prakrishi', 'Vaarsa'), 'PRAKRISHI', 'VAARSA')
WHERE name LIKE '%Prakrishi%';

UPDATE shopping
SET name = REPLACE(REPLACE(REPLACE(name, 'Prakrishi', 'Vaarsa'), 'prakrishi', 'Vaarsa'), 'PRAKRISHI', 'VAARSA'),
    description = REPLACE(REPLACE(REPLACE(description, 'Prakrishi', 'Vaarsa'), 'prakrishi', 'Vaarsa'), 'PRAKRISHI', 'VAARSA')
WHERE name LIKE '%Prakrishi%' OR description LIKE '%Prakrishi%';

UPDATE shopping_description
SET li1 = REPLACE(REPLACE(REPLACE(li1, 'Prakrishi', 'Vaarsa'), 'prakrishi', 'Vaarsa'), 'PRAKRISHI', 'VAARSA'),
    li3 = REPLACE(REPLACE(REPLACE(li3, 'Prakrishi', 'Vaarsa'), 'prakrishi', 'Vaarsa'), 'PRAKRISHI', 'VAARSA')
WHERE li1 LIKE '%Prakrishi%' OR li3 LIKE '%Prakrishi%';
