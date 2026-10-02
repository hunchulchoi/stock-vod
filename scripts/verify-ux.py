#!/usr/bin/env python3
"""Rendered WordPress UX regression checks; run against the local stack."""
import os
import unittest
from html.parser import HTMLParser
from urllib.request import urlopen

BASE = os.environ.get('SV_BASE_URL', 'http://localhost:8080').rstrip('/')

class Page(HTMLParser):
    def __init__(self, html):
        super().__init__()
        self.elements = []
        self.words = []
        self.skip = 0
        self.feed(html)
    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        self.elements.append((tag, attrs))
        if tag in ('script', 'style'):
            self.skip += 1
    def handle_endtag(self, tag):
        if tag in ('script', 'style'):
            self.skip -= 1
    def handle_data(self, data):
        if not self.skip and data.strip():
            self.words.append(data.strip())
    def has(self, tag=None, **attrs):
        return any((not tag or t == tag) and all(a.get(k) == v for k, v in attrs.items()) for t, a in self.elements)
    def classes(self, name):
        return [a for _, a in self.elements if name in a.get('class', '').split()]

def load(path='/'):
    with urlopen(BASE + path, timeout=30) as response:
        return Page(response.read().decode())

class KoreanUX(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.home = load()
    def test_document_language(self):
        self.assertTrue(self.home.has('html', lang='ko-KR'))
    def test_navigation_and_accessible_current_page(self):
        self.assertEqual(len(self.home.classes('sv-header')), 1)
        self.assertEqual(len(self.home.classes('sv-mobile-nav')), 1)
        self.assertTrue(self.home.has('a', href=BASE + '/', **{'aria-current': 'page'}))
        for label in ['강의', '전자책', '내 강의실', '로그인', '본문으로 이동']:
            self.assertIn(label, self.home.words)
        self.assertTrue(self.home.has('div', id='content', tabindex='-1'))
    def test_no_default_english_navigation(self):
        for label in ['Stock VOD', 'Shop', 'Cart', 'Checkout', 'Dashboard', 'My account', 'Sample Page', 'Skip to content']:
            self.assertNotIn(label, self.home.words)
    def test_home_hierarchy_and_pdf_conditions(self):
        for title in ['오늘의 시장', '금융 소식', '무료로 시작하는 투자 공부', '배운 내용을 내 것으로']:
            self.assertIn(title, self.home.words)
        self.assertTrue(self.home.has('a', href='#sv-courses'))
        self.assertTrue(self.home.has('section', id='sv-courses', **{'class': 'sv-courses', 'aria-label': '무료 특강'}))
        self.assertIn('가입 후 이 페이지에서 바로 다운로드할 수 있습니다.', self.home.words)
        self.assertTrue(self.home.classes('sv-benefits'))
    def test_market_and_free_playback_preserved(self):
        self.assertEqual(len(self.home.classes('sv-widget')), 1)
        self.assertTrue(self.home.classes('sv-news'))
        self.assertIn('매일경제 · 증권', self.home.words)
        self.assertGreaterEqual(len(self.home.classes('sv-card--course')), 3)
        for card in self.home.classes('sv-card--course'):
            self.assertTrue(card.get('data-video'))
        self.assertTrue(self.home.has('div', role='dialog', **{'aria-modal': 'true'}))
    def test_account_and_catalog_korean(self):
        for path, expected in [('/my-account/', '로그인'), ('/shop/', '전자책'), ('/courses/', '강의'), ('/instructor-registration/', '전문가 등록'), ('/student-registration/', '회원가입')]:
            with self.subTest(path=path):
                page = load(path)
                self.assertTrue(page.has('html', lang='ko-KR'))
                self.assertIn(expected, page.words)
                if path == '/my-account/':
                    self.assertTrue(any('회원가입' in word for word in page.words))
                    self.assertFalse(any('Your personal data' in word for word in page.words))
                for label in ['Shop', 'My account', 'Login', 'Username or email address', 'Password', 'Add to cart', 'All Courses', 'Uncategorized', 'Ooh! Access Denied']:
                    self.assertNotIn(label, page.words)
    def test_expert_registration_is_available(self):
        page = load('/instructor-registration/')
        self.assertTrue(page.has('form', id='tutor-registration-form'))
        self.assertTrue(page.has('input', name='tutor_action', value='tutor_register_instructor'))
        self.assertIn('전문가로 등록하기', page.words)
        self.assertFalse(page.has('img', alt='disabled'))
if __name__ == '__main__':
    unittest.main(verbosity=2)
