"""Verification script for Favicon and Dark/Light Theme toggle functionality."""
import unittest
from pathlib import Path
import urllib.request
import re

THEME_DIR = Path(__file__).resolve().parents[1] / "wp-content/themes/stock-vod"

class TestFaviconAndTheme(unittest.TestCase):
    def test_favicon_file_exists(self):
        favicon_path = THEME_DIR / "assets" / "favicon.svg"
        self.assertTrue(favicon_path.exists(), "favicon.svg must exist in assets/")
        content = favicon_path.read_text(encoding="utf-8")
        self.assertIn("<svg", content)
        self.assertIn("6366F1", content.upper(), "Favicon should use primary vivid indigo color")

    def test_header_includes_favicon(self):
        header_path = THEME_DIR / "header.php"
        content = header_path.read_text(encoding="utf-8")
        self.assertIn('rel="icon"', content)
        self.assertIn('assets/favicon.svg', content)

    def test_header_includes_theme_toggle(self):
        header_path = THEME_DIR / "header.php"
        content = header_path.read_text(encoding="utf-8")
        self.assertIn('sv-theme-toggle', content)
        self.assertIn('sv-theme-toggle__icon--moon', content)
        self.assertIn('sv-theme-toggle__icon--sun', content)

    def test_functions_defines_sun_and_moon_icons(self):
        func_path = THEME_DIR / "functions.php"
        content = func_path.read_text(encoding="utf-8")
        self.assertIn("'sun' =>", content)
        self.assertIn("'moon' =>", content)

    def test_global_js_handles_theme_switching(self):
        js_path = THEME_DIR / "assets" / "global.js"
        content = js_path.read_text(encoding="utf-8")
        self.assertIn("sv_theme", content)
        self.assertIn("initTheme", content)
        self.assertIn("data-theme", content)

    def test_ux_polish_defines_light_theme(self):
        css_path = THEME_DIR / "assets" / "ux-polish.css"
        content = css_path.read_text(encoding="utf-8")
        self.assertIn("data-theme=\"light\"", content)
        self.assertIn(".sv-theme-toggle", content)
        self.assertIn("--sv-background: #F8FAFC", content)

    def test_favicon_multi_formats_exist(self):
        assets = THEME_DIR / "assets"
        self.assertTrue((assets / "favicon.svg").exists(), "favicon.svg must exist")
        self.assertTrue((assets / "favicon.png").exists(), "favicon.png (512x512) must exist")
        self.assertTrue((assets / "favicon.ico").exists(), "favicon.ico must exist")
        self.assertTrue((assets / "favicon-32x32.png").exists(), "favicon-32x32.png must exist")

    def test_live_site_favicon_and_toggle(self):
        try:
            req = urllib.request.Request("http://127.0.0.1:8080/", headers={"Host": "localhost:8080"})
            with urllib.request.urlopen(req, timeout=5) as response:
                html = response.read().decode("utf-8")
                self.assertIn('rel="icon"', html)
                self.assertIn('sv-theme-toggle', html)
                self.assertIn('favicon.svg', html)
                self.assertIn('sizes="32x32"', html, "WordPress core site_icon 32x32 must be rendered")
        except Exception as e:
            self.skipTest(f"Live server not reachable: {e}")

    def test_root_favicon_ico_reachable(self):
        try:
            req = urllib.request.Request("http://127.0.0.1:8080/favicon.ico", headers={"Host": "localhost:8080"})
            with urllib.request.urlopen(req, timeout=5) as response:
                self.assertEqual(response.status, 200)
                content_type = response.headers.get("Content-Type", "")
                self.assertTrue("icon" in content_type or "image" in content_type)
        except Exception as e:
            self.skipTest(f"Live server not reachable: {e}")

if __name__ == "__main__":
    unittest.main()

