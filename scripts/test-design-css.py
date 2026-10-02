"""Standalone CSS contracts: python3 scripts/test-design-css.py.

Use only the standard library. Parse rule blocks (including media queries),
not text fragments, so comments, desktop-only fixes and later overrides cannot
make a regression pass. These tests cover the stylesheet contract; they do not
replace browser checks against the installed Astra/WooCommerce/Tutor versions.
"""

from dataclasses import dataclass
from pathlib import Path
import re
import unittest


CSS_PATH = Path(__file__).resolve().parents[1] / "wp-content/themes/stock-vod/assets/global.css"
TOKENS = {
    "background": "#0B0E14", "surface": "#151C28",
    "surface-active": "#1E293B", "border": "#252D3D",
    "text-primary": "#F8FAFC", "text-secondary": "#94A3B8",
    "text-muted": "#64748B", "primary": "#6366F1",
    "primary-hover": "#818CF8", "rise": "#F04452",
    "fall": "#3182F6", "promotion": "#F59E0B",
}


def split_top_level(text, separator):
    """Keep commas/semicolons inside functions and quoted values intact."""
    start, depth, quote, escaped = 0, 0, None, False
    for index, char in enumerate(text):
        if escaped:
            escaped = False
        elif char == "\\":
            escaped = True
        elif quote:
            if char == quote:
                quote = None
        elif char in "\"'":
            quote = char
        elif char in "([":
            depth += 1
        elif char in ")]":
            depth -= 1
        elif char == separator and depth == 0:
            yield text[start:index].strip()
            start = index + 1
    yield text[start:].strip()


@dataclass
class Rule:
    selectors: tuple
    declarations: dict
    media: tuple


def parse_rules(css, media=()):
    """Read balanced blocks; fail on malformed CSS instead of ignoring it."""
    css = re.sub(r"/\*.*?\*/", "", css, flags=re.S)
    position = 0
    while position < len(css):
        if not css[position:].strip():
            break
        opening = css.find("{", position)
        if opening < 0:
            raise ValueError("CSS rule has no opening brace")
        header = css[position:opening].strip()
        depth, quote, escaped, cursor = 1, None, False, opening + 1
        while cursor < len(css) and depth:
            char = css[cursor]
            if escaped:
                escaped = False
            elif char == "\\":
                escaped = True
            elif quote:
                if char == quote:
                    quote = None
            elif char in "\"'":
                quote = char
            elif char == "{":
                depth += 1
            elif char == "}":
                depth -= 1
            cursor += 1
        if depth or quote:
            raise ValueError("CSS block is not closed")
        content = css[opening + 1:cursor - 1]
        if header.startswith("@media"):
            yield from parse_rules(content, media + (header[6:].strip(),))
        elif not header.startswith("@"):
            declarations = {}
            for declaration in split_top_level(content, ";"):
                if not declaration:
                    continue
                if ":" not in declaration:
                    raise ValueError(f"Invalid CSS declaration: {declaration}")
                key, value = declaration.split(":", 1)
                declarations[key.strip()] = value.strip()
            yield Rule(tuple(split_top_level(header, ",")), declarations, media)
        position = cursor


class DesignCSS(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.css = CSS_PATH.read_text(encoding="utf-8")
        cls.rules = list(parse_rules(cls.css))

    def style(self, selector, width=1440, reduced=False):
        """Resolve an explicitly targeted selector's applicable rules in order.

        This intentionally does not simulate DOM selector matching/inheritance.
        It handles importance and viewport/motion conditions for each contract.
        """
        result, priorities = {}, {}
        for rule in self.rules:
            if selector not in rule.selectors:
                continue
            applies = True
            for condition in rule.media:
                for limit, pixels in re.findall(r"(min|max)-width:\s*(\d+)px", condition):
                    applies &= width >= int(pixels) if limit == "min" else width <= int(pixels)
                if "prefers-reduced-motion: reduce" in condition:
                    applies &= reduced
            if not applies:
                continue
            for key, value in rule.declarations.items():
                important = bool(re.search(r"\s*!important$", value))
                if key not in result or important >= priorities[key]:
                    result[key] = re.sub(r"\s*!important$", "", value)
                    priorities[key] = important
        return result

    def expect(self, selector, property_name, expected, **viewport):
        self.assertEqual(self.style(selector, **viewport).get(property_name), expected,
                         f"{selector}: {property_name} {viewport}")

    def test_exact_design_tokens_and_dimensions(self):
        for name, value in TOKENS.items():
            with self.subTest(token=name):
                self.expect(":root", f"--sv-{name}", value)
        self.expect(":root", "--sv-content-max", "1280px")
        self.expect(":root", "--sv-radius-card", "16px")
        self.expect(":root", "--sv-radius-btn", "12px")
        self.expect(":root", "--sv-radius-modal", "20px")
        # A component or breakpoint must not silently redefine a palette token.
        for rule in self.rules:
            for name, value in TOKENS.items():
                if f"--sv-{name}" in rule.declarations:
                    self.assertEqual(rule.declarations[f"--sv-{name}"], value)

    def test_responsive_grid_and_market_contract(self):
        for width, columns in ((1440, "repeat(4, 1fr)"), (1199, "repeat(2, 1fr)"),
                               (768, "repeat(2, 1fr)"), (767, "1fr"), (360, "1fr")):
            with self.subTest(width=width):
                self.expect(".sv-card-grid", "grid-template-columns", columns, width=width)
        self.expect(".sv-market", "grid-template-columns", "6fr 4fr")
        self.expect(".sv-market", "grid-template-columns", "1fr", width=1199)

    def test_product_and_tutor_lists_share_responsive_columns(self):
        for selector in ("body .woocommerce ul.products", "body .tutor-course-list"):
            for width, columns in ((1440, "repeat(4, 1fr)"), (1199, "repeat(2, 1fr)"), (360, "1fr")):
                with self.subTest(selector=selector, width=width):
                    self.expect(selector, "display", "grid", width=width)
                    self.expect(selector, "grid-template-columns", columns, width=width)
        # Woo's float widths and clearfix pseudo-elements must not create extra columns.
        self.expect("body .woocommerce ul.products li.product", "width", "auto")
        self.expect("body .woocommerce ul.products::before", "display", "none")
        self.expect("body .woocommerce ul.products::after", "display", "none")

    def test_page_body_selectors_do_not_require_a_nested_page_body(self):
        for rule in self.rules:
            for selector in rule.selectors:
                self.assertNotRegex(selector, r"body\s+\.woocommerce-(?:cart|checkout|page)(?![\w-])",
                                    "WooCommerce page classes are on body itself")

    def test_korean_typography_and_readable_guidance(self):
        self.assertIn("Pretendard", self.style("body")["font-family"])
        self.expect("body", "word-break", "keep-all")
        self.expect("body", "line-height", "1.6")
        for selector in (".sv-hero__note", ".sv-hero__visual-note", ".sv-section-head__desc",
                         ".sv-footer__note", ".sv-lesson__meta", ".sv-acc__count"):
            with self.subTest(selector=selector):
                self.expect(selector, "color", "var(--sv-text-secondary)")

    def test_keyboard_focus_visible_covers_all_controls(self):
        for selector in ("a:focus-visible", "button:focus-visible", "input:focus-visible",
                         "select:focus-visible", "textarea:focus-visible", "summary:focus-visible",
                         '[tabindex]:focus-visible'):
            with self.subTest(selector=selector):
                self.expect(selector, "outline", "2px solid var(--sv-primary-hover)")
                self.expect(selector, "outline-offset", "3px")

    def test_reduced_motion_stops_all_animations_and_transitions(self):
        for selector in ("*", "*::before", "*::after"):
            with self.subTest(selector=selector):
                self.expect(selector, "animation", "none", reduced=True)
                self.expect(selector, "transition", "none", reduced=True)
                self.expect(selector, "scroll-behavior", "auto", reduced=True)
                self.assertNotEqual(self.style(selector).get("animation"), "none")

    def test_mobile_navigation_is_four_columns_and_reserves_safe_area(self):
        self.expect(".sv-mobile-nav", "display", "none")
        for width in (767, 360):
            with self.subTest(width=width):
                self.expect(".sv-mobile-nav", "display", "grid", width=width)
                self.expect(".sv-mobile-nav", "grid-template-columns", "repeat(4, 1fr)", width=width)
                self.expect(".sv-mobile-nav", "position", "fixed", width=width)
                self.expect(".sv-mobile-nav", "padding-bottom", "env(safe-area-inset-bottom, 0px)", width=width)
                self.expect("body.sv-has-mobile-nav", "padding-bottom",
                            "calc(64px + env(safe-area-inset-bottom, 0px))", width=width)
        self.assertNotIn("padding-bottom", self.style("body.sv-has-mobile-nav"))
        self.expect(".sv-mobile-nav__link", "min-height", "64px", width=360)

    def test_purchase_bar_replaces_mobile_navigation(self):
        self.expect("body.sv-has-purchase-bar .sv-mobile-nav", "display", "none", width=360)
        self.expect("body.sv-has-purchase-bar", "padding-bottom",
                    "calc(64px + env(safe-area-inset-bottom, 0px))", width=360)

    def test_active_menu_and_svg_icons(self):
        for selector in ('.sv-header__nav a[aria-current="page"]',
                         '.sv-mobile-nav__link[aria-current="page"]'):
            with self.subTest(selector=selector):
                self.expect(selector, "background", "var(--sv-surface-active)", width=360)
                self.expect(selector, "color", "var(--sv-text-primary)", width=360)
        self.expect(".sv-mobile-nav__link svg", "fill", "none")
        self.expect(".sv-mobile-nav__link svg", "stroke", "currentColor")

    def test_astra_dark_page_and_surfaces_are_not_hidden(self):
        for selector in ("body .site", "body .site-content", "body .ast-primary-header-bar",
                         "body .ast-mobile-header-content", "body .site-footer"):
            with self.subTest(selector=selector):
                self.expect(selector, "background", "var(--sv-background)")
                self.assertNotEqual(self.style(selector).get("display"), "none")
        for selector in ("body.ast-separate-container .ast-article-single",
                         "body.ast-separate-container .ast-article-post"):
            self.expect(selector, "background", "var(--sv-surface)")

    def test_woocommerce_and_tutor_dark_surfaces(self):
        for selector in ("body .woocommerce div.product .woocommerce-tabs .panel",
                         "body.woocommerce-cart .cart-collaterals .cart_totals",
                         "body.woocommerce-checkout #payment",
                         "body .woocommerce .woocommerce-MyAccount-content",
                         "body .wc-block-components-order-summary",
                         "body .tutor-card", "body .tutor-course-details-widget",
                         "body .tutor-course-topic", "body .tutor-dashboard-content"):
            with self.subTest(selector=selector):
                self.expect(selector, "background", "var(--sv-surface)")
                self.expect(selector, "color", "var(--sv-text-primary)")

    def test_form_and_table_surfaces_and_touch_targets(self):
        for selector in (".sv-input", 'input[type="text"]', "select", "textarea",
                         "body .woocommerce form .form-row .input-text", "body .tutor-form-control"):
            with self.subTest(selector=selector):
                self.expect(selector, "background", "var(--sv-surface)")
                self.expect(selector, "color", "var(--sv-text-primary)")
                height = self.style(selector).get("min-height", "0px")
                self.assertRegex(height, r"^\d+px$")
                self.assertGreaterEqual(int(height[:-2]), 48, selector)
        for selector in ("body .woocommerce table.shop_table", "body .tutor-table"):
            self.expect(selector, "background", "var(--sv-surface)")
            self.expect(selector, "color", "var(--sv-text-primary)")
        for selector in (".sv-btn", "body .woocommerce a.button", "body .tutor-btn"):
            self.expect(selector, "min-height", "48px")

    def test_icon_controls_fit_the_ticker_and_modal(self):
        self.expect(".sv-ticker__pause", "min-height", "44px")
        self.expect(".sv-lightbox__close", "padding", "0")

    def test_korean_news_and_empty_state_remain_visible(self):
        self.expect(".sv-news", "background", "var(--sv-surface)")
        self.expect(".sv-news", "min-height", "400px")
        self.expect(".sv-news__empty", "display", "flex")
        self.expect(".sv-news__empty", "position", "static")
        for selector in (".sv-news__source", ".sv-news__notice", ".sv-news__list time"):
            self.expect(selector, "color", "var(--sv-text-secondary)")

    def test_actions_precede_guidance_and_account_link_fits_mobile(self):
        self.expect(".sv-hero__actions .sv-btn", "order", "0")
        self.expect(".sv-hero__note", "order", "1")
        self.expect(".sv-header__account", "min-height", "44px", width=360)
        self.expect(".sv-header__account", "padding", "8px 12px", width=360)

    def test_hero_guide_and_benefits_structure(self):
        self.expect(".sv-hero", "display", "grid")
        self.expect(".sv-hero", "grid-template-columns", "minmax(0, 6fr) minmax(0, 4fr)")
        self.expect(".sv-hero", "text-align", "left")
        self.expect(".sv-hero__title", "font-size", "40px")
        self.expect(".sv-hero__title", "font-size", "28px", width=360)
        self.expect(".sv-hero", "grid-template-columns", "1fr", width=360)
        for selector in (".sv-hero__copy", ".sv-hero__visual", ".sv-hero__steps", ".sv-hero__step",
                         ".sv-guide-preview", ".sv-guide-preview__label", ".sv-guide-preview__title",
                         ".sv-guide-preview__row", ".sv-benefits", ".sv-benefits__copy",
                         ".sv-benefits__visual", ".sv-benefits__actions", ".sv-section-head",
                         ".sv-section-head__eyebrow", ".sv-section-head__title", ".sv-section-head__link",
                         ".sv-market__heading", ".sv-header__inner", ".sv-header__brand", ".sv-header__mark",
                         ".sv-header__account", ".sv-header__toggle", ".sv-header__mobile-menu",
                         ".sv-header__mobile-links", ".sv-footer__inner", ".sv-footer__brand",
                         ".sv-footer__links"):
            with self.subTest(selector=selector):
                self.assertTrue(self.style(selector), f"Missing component: {selector}")

    def test_course_card_thumbnail_play_and_footer(self):
        self.expect(".sv-card--course", "display", "flex")
        self.expect(".sv-card--course", "flex-direction", "column")
        self.expect(".sv-card__media", "aspect-ratio", "16 / 9")
        self.expect(".sv-card__media", "position", "relative")
        self.expect(".sv-card__play", "position", "absolute")
        self.expect(".sv-card__play", "min-width", "44px")
        self.expect(".sv-card__footer", "margin-top", "auto")
        self.assertTrue(self.style(".sv-card__action"))

    def test_no_decorative_gradients_or_iframe_content_overrides(self):
        for rule in self.rules:
            for value in rule.declarations.values():
                self.assertNotRegex(value, r"(?:linear|radial|conic)-gradient\(")
            for selector in rule.selectors:
                self.assertNotRegex(selector, r"iframe\s+[.#\w*]", "Cannot style cross-origin iframe content")

    def test_secondary_text_contrast_on_both_dark_surfaces(self):
        def luminance(hex_color):
            channels = [int(hex_color[i:i + 2], 16) / 255 for i in (1, 3, 5)]
            linear = [c / 12.92 if c <= .04045 else ((c + .055) / 1.055) ** 2.4 for c in channels]
            return sum(c * weight for c, weight in zip(linear, (.2126, .7152, .0722)))
        for background in ("background", "surface", "surface-active"):
            ratio = (luminance(TOKENS["text-secondary"]) + .05) / (luminance(TOKENS[background]) + .05)
            self.assertGreaterEqual(ratio, 4.5, background)


if __name__ == "__main__":
    unittest.main(verbosity=2)
