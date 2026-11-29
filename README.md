# TLDers Hosting Calculator

Help visitors choose the right hosting. Based on their site type and traffic, the calculator estimates bandwidth, storage and peak load, recommends a hosting type with RAM and CPU guidance and a typical price, and lists matching providers.

**Requires:** [TLDers Core](https://github.com/tlderscom/tlders-core-wordpress) **0.3.0 or newer**.
**Works with:** [TLDers Hosting Affiliates](https://github.com/tlderscom/tlders-hosting-affiliates-wordpress) (optional): "Hosts that fit" lists your providers of the recommended type.

**Requirements:** WordPress 6.5+, PHP 8.0+.

## What visitors enter
Type of site (static, blog, WordPress, online shop, web app), visitors per month, pages per visit, average page size (pre-filled per site type), current files and database size, yearly growth, and email accounts. Results update as they type.

## How it estimates
These are simple, explainable rules of thumb, shown to the visitor:
- **Page views:** visitors × pages per visit.
- **Bandwidth:** page views × page size, plus 25% headroom, grown by a year of growth.
- **Peak visitors at once:** 60 seconds per page view, with peak traffic 5× the average.
- **Server load:** peak visitors weighted by site type. A shop counts double; a static site barely counts.
- **Storage:** content plus 2 GB per mailbox, grown, with 50% headroom and at least 5 GB.
- **Recommendation:** shared, managed WordPress, VPS, cloud or dedicated, based on load and bandwidth.
  - Shops get at least managed hosting, and web apps at least a VPS.
  - RAM and CPU are estimated for anything above shared hosting.
  - Above 1 TB of monthly traffic, the calculator suggests a CDN.
- **Typical price:** a market range for the recommended type.

## Shortcode
| Example | Shows |
|---|---|
| `[tlders_hosting_calculator]` | The calculator |
| `[tlders_hosting_calculator type="shop" visitors="20000"]` | Pre-filled for a shop with 20,000 visitors |

## Free and Pro
Everything above is free and complete. [TLDers Pro](https://tlders.com/) adds:
- **Your own rules:** change the thresholds (peak load and bandwidth per plan), price ranges and rules of thumb in **TLDers → Hosting Calculator**.
- **"Email me my results":** visitors can email themselves the estimate; addresses are kept as leads (with an optional newsletter opt-in) and can be exported as CSV.
- **Saved presets:** several calculators with their own title, defaults and hidden fields, e.g. `[tlders_hosting_calculator preset="shop"]`.
- **Calculator report:** the site types and traffic visitors enter, the plans recommended and the hosts clicked.

**Hooks** (version 0.2.0):
- `tlders_calc_rules`, `tlders_calc_site_types` and `tlders_calc_plan_types` filter the rules of thumb (each receives the preset); `tlders_calc_estimate` filters the result.
- `tlders_calc_form` sets the form defaults, hidden fields and title; `tlders_calc_rendered` runs after the form; the `tlders:calc` browser event carries each result.

## Your data
Settings are removed on uninstall only if you choose to delete data. See `uninstall.php`.

## Install
Copy this folder to `wp-content/plugins/tlders-hosting-calculator/` (the folder must be named `tlders-hosting-calculator`), or zip it and upload it in **Plugins → Add New → Upload**. Then activate it.
