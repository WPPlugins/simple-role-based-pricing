# User guide — Simple Role Based Pricing

*Version 2.7.1*

Day-to-day reference. If you understand this document, you can run wholesale, VIP, or member prices without touching PHP.

French version: [MODE-DEMPLOI.md](MODE-DEMPLOI.md)

---

## 1. What is this plugin?

**Simple Role Based Pricing** changes the WooCommerce price a logged-in customer pays, based on their WordPress user role.

The daily job is short:

1. open **WooCommerce → Settings → Role Based Pricing**;
2. pick a role;
3. turn the rule **on**;
4. choose percentage, fixed amount, or a final price;
5. save.

Everything else (categories, dates, one-off user exceptions) is optional. You only open those blocks when the catalog is not “one rate for the whole role”.

The plugin does not create roles. If you need a `wholesale` role, add it with WordPress or a role editor, then price it here.

---

## 2. Requirements

- **WooCommerce** 8.0 or higher (tested up to 11.0).
- WordPress 5.0 or higher (tested up to 7.1).
- PHP 7.4 or higher.
- Customers who should see a role price must be **logged in** and have that role.

Guests always see the catalog (regular) price.

---

## 3. Configure a role (step by step)

Do this once per role you want to price.

1. **WooCommerce → Settings → Role Based Pricing**.
2. **Select Role** — the rest of the page is for that role until you save.
3. **Enable** — off means the role is ignored, even if values are filled in.
4. **Apply To**
   - **All Products** — one discount for the whole catalog.
   - **Specific Categories** — only products in the categories you pick. Each category can stay on **Global** (the role default) or use its own type and value.
5. **Discount type and value**
   - **Percentage** — `20` means 20% off the regular price.
   - **Fixed amount** — subtract that amount in the store currency.
   - **Fixed price** — the customer pays exactly that number.
6. **Planning** (optional) — start and/or end datetime. Empty = no schedule, the rule stays valid while Enable is on.
7. **Save changes**.

The **Overview** table at the bottom is a read-only summary of every role: enabled or not, type, value, all products vs categories, scheduled / active / expired.

You can collapse or reorder the blocks on this screen. That only changes *your* admin layout. It does not change prices. **Generate with AI** sits under Overview; the **Page layout map** is last (collapsed by default). Both are listed in the Context panel so you can jump to them.

---

## 4. Who pays what (priority)

When several prices could apply, the plugin uses this order:

1. **Native WooCommerce sale** on the product — the role rule does **not** stack on a sale price.
2. **Price typed on the product or variation for this role** — only with the advanced options on (section 10).
3. **Individual user price** — set on the WordPress profile (see below). Beats the role.
4. **Category rule** — if Apply To is categories and the product is in a selected category.
5. **All-products role rule** — if Apply To is all products.
6. **No rule** — a guest, a disabled role, or a product outside the selected categories. The price already on the product stays, including one set by another plugin.

Variable products: each **variation** is priced, and the parent shows the min–max range of the prices **this customer** pays.

Cart: totals are recalculated when the customer logs in, so a guest cart picks up the role price after sign-in.

Admin screens and REST requests made by a shop manager keep the original catalog prices (exports and back-office stay clean).

---

## 5. One user, different price than their role

When a single account should not follow the role:

1. **Users →** edit the profile.
2. Find **Simple Role Based Pricing - Individual**.
3. Set a type and value, or **None (Use Role Default)** to drop the override.
4. Update the user.

That override applies to the whole catalog for that user. It does not use the category picker.

---

## 6. Typical setups

**Wholesale −20% everywhere**  
Role `wholesale`, Enable on, Apply To = All Products, Percentage, `20`. No dates.

**Members: −10% on one category, −25% on another**  
Apply To = Specific Categories. Select both categories. Set the role default to 10% (that is **Global**). On the second category, switch type/value to 25%.

**Staff week**  
Enable on, set dates in Planning. Outside the window the rule is ignored even if Enable is still on.

**One VIP who should pay a flat price**  
Leave the role rule as it is. On that user’s profile, Fixed price + the amount.

---

## 7. If a price looks wrong

- Confirm the customer is logged in and has the role you configured (Users → their profile).
- Confirm **Enable** is on for that role and you clicked **Save**.
- If the product is **on sale** in WooCommerce, the sale wins. End the sale or test with a product that is not on sale.
- If Apply To is categories, the product must be in a selected category (variations inherit the parent’s categories).
- If Planning dates are set, check the Overview status: Scheduled / Active / Expired.
- If an individual override is set on the user, it beats the role — clear it to test the role rule.

Debug logging only runs when `WP_DEBUG` and `WP_DEBUG_LOG` are both true. Messages go to the standard WordPress `wp-content/debug.log`, prefixed with `[simple-role-based-pricing]`. Leave debug off on production unless you are diagnosing.

---

## 8. What this plugin does not do

- It does not hide prices or the Add to cart button, unless you turn on **Visitors not logged in** in the advanced options.
- It does not create user roles.
- It does not edit prices from the product list (no Quick Edit / bulk edit).
- It does not stack on top of a WooCommerce sale price.

Those are separate jobs. This plugin’s job is: **this role pays this price**.

---

## 9. AI (WordPress 6.9+)

On WordPress 6.9 or later you can drive the same role rules from an AI assistant, or from a field on the settings screen. The pricing engine does not change.

**On the settings screen**

**WooCommerce → Settings → Role Based Pricing**: below Overview, the **Generate with AI** block (also listed in the Context panel) has a text field and **Generate** that save a rule from a sentence (example: “Set all subscriber products to 50% off”). Generate runs three short checks (connector, read the sentence, save). If the AI plugin is not installed, that line is only a short note with a link.

**Requirements**

- WordPress **6.9 or later** (Abilities API). WordPress 5.0–6.8 ignores these abilities; use the settings screen as usual.
- The official [AI](https://wordpress.org/plugins/ai/) plugin and a connector, if you want chat-style control.
- A user who can **manage WooCommerce** (Shop manager or Administrator).

**Abilities**

1. `simple-role-based-pricing/set-role-discount` — create or update a role rule (all products, or selected categories).
2. `simple-role-based-pricing/get-role-pricing` — read existing rules (optional role slug; only rows already in the database).
3. `simple-role-based-pricing/remove-role-discount` — delete a role rule (does not delete the WordPress role).

**Example phrases** (generic — any role, type, and value work)

- “Set all products for role subscriber to 50% off.”
- “Give wholesale a fixed 10 amount off, only on the Hoodies category.”
- “What pricing is saved for the wholesale role?”
- “Remove the discount for role subscriber.”

`set-role-discount` inputs: `role` (slug), `discount_type` (`percentage` / `fixed` / `fixed_price`), `discount_value`, optional `categories` (product_cat IDs, slugs, or names; empty = all products), optional `date_start` / `date_end`, optional `enabled` (default true).

---

## 10. Advanced options (optional)

The basic screen stays as simple as it is. If you need more, open the **Advanced options** block at the bottom of **WooCommerce → Settings → Role Based Pricing** (also listed in the Context panel) and tick **Turn on advanced options**. It applies instantly, no Save click. Untick it and the plugin goes back to the basic behaviour at once; what you typed is kept, not deleted.

- **Visitors not logged in**: hide prices and the Add to cart button; visitors see a "Log in to see prices" link (you can change the text). This hides prices on the shop pages. It is not a protection for your data.
- **Price shown to logged-in customers**: the regular price struck through then their price (default), or their price only.
- **Customer with several roles**: the first role that has a rule wins (default), or the lowest price wins.
- **Subcategories**: a rule on a category also covers its subcategories.
- **Prices per role on a product or a variation**: under the sale price, one field per role. A price typed there wins over the role rule. A native WooCommerce sale still wins over it.
- **CSV**: in **Products → Export / Import** there is one column per role, named `Role price: <role slug>`. On import, an empty cell leaves the price as it is; to remove a price, clear the field on the product.
