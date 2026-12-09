# Reference data

`fl-zcta-2023.csv`: Florida ZIP Code Tabulation Areas (ZIPs 32000–34999) with their interior point
(latitude, longitude), taken from the US Census Bureau 2023 Gazetteer file `2023_Gaz_zcta_national.txt`
(public domain). Load with `php artisan places:import-zips`. Distances for delivery zones are straight
lines from the office to the ZIP's point (Notion I2: no paid map service).
