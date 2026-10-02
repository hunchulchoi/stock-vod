from pathlib import Path
import unittest
class Infrastructure(unittest.TestCase):
 def test_always_available(self):
  s=Path('compose.yaml').read_text()
  self.assertNotIn('sablier-stock-cafe@file',s)
  self.assertNotIn('sablier.enable: "true"',s)
  self.assertGreaterEqual(s.count('restart: unless-stopped'),2)
 def test_hide_runtime_headers(self):
  self.assertIn('expose_php = Off',Path('docker/php/uploads.ini').read_text())
  self.assertIn('fastcgi_hide_header X-Powered-By;',Path('nginx/conf.d/default.conf').read_text())
if __name__=='__main__':unittest.main()
