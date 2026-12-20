"""Local route ordering/allowlist contract; actual PHP generator tests run only if PHP is installed."""
import copy
import json
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[1]
GENERATOR = ROOT/"scripts/build_public_routes_v120.php"
REGISTRY = json.loads((ROOT/"config/app_clean_routes_v119.json").read_text())
ACTUAL = (ROOT/"public/.htaccess").read_text()
XML = r"RewriteRule ^blog-sitemap\.xml/?$ blog_sitemap.php [END,NC]"
ROUTE = {"path":"/blog-sitemap.xml","script":"public/blog_sitemap.php","zone":"public"}


class StaticRouteContract(unittest.TestCase):
    def test_registry_and_explicit_rule(self):
        self.assertEqual([r for r in REGISTRY["routes"] if "." in r["path"]],[
            {"path":"/robots.txt","script":"public/site_sitemap.php","zone":"public"},
            {"path":"/sitemap.xml","script":"public/site_sitemap.php","zone":"public"}, ROUTE])
        self.assertEqual(ACTUAL.count(XML),1)
        deny=next(i for i,line in enumerate(ACTUAL.splitlines()) if "(?:env|ini|" in line)
        self.assertLess(ACTUAL.splitlines().index(XML),deny)

    def test_first_matching_rule_for_sitemap_and_protected_artifacts(self):
        rules=[re.match(r"^RewriteRule (\S+) (\S+) ",line) for line in ACTUAL.splitlines()]
        def target(path):
            for m in filter(None,rules):
                if re.search(m[1],path,re.I): return m[2]
        for path in ["blog-sitemap.xml","blog-sitemap.xml/"]:
            self.assertEqual(target(path),"blog_sitemap.php")
        for path in ["private.xml","blog-sitemapXxml.xml","db.json","secret.txt","blog_sitemap.php",".config"]:
            self.assertEqual(target(path),"-")
        self.assertNotEqual(target("blog-sitemap.xml/extra"),"blog_sitemap.php")

    def test_all_current_registry_routes_resolve(self):
        rules=[re.match(r"^RewriteRule (\S+) (\S+) ",line) for line in ACTUAL.splitlines()]
        for row in REGISTRY["routes"]:
            sample=row["path"].lstrip("/").replace("{id}","7").replace("{dataset}","data_7")
            with self.subTest(path=row["path"]):
                first=next((m[2] for m in filter(None,rules) if re.search(m[1],sample,re.I)),None)
                self.assertEqual(first,row["script"].removeprefix("public/"))

    def test_generator_preserves_exact_special_case_not_generic_xml(self):
        source=GENERATOR.read_text()
        self.assertIn("$path==='/blog-sitemap.xml'&&$script==='public/blog_sitemap.php'&&($route['zone']??null)==='public'",source)
        self.assertIn(XML,source)
        self.assertIn('implode("\\n",$publicXml)',source)
        self.assertLess(source.index('implode("\\n",$publicXml)'),source.index('(?:env|ini|'))
        self.assertIn("if($check)",source)


@unittest.skipUnless(shutil.which("php"),"PHP runtime not available; actual generator execution NOT verified")
class ActualGenerator(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root=Path(self.tmp.name)
        (self.root/"scripts").mkdir()
        (self.root/"config").mkdir()
        shutil.copyfile(GENERATOR,self.root/"scripts/build_public_routes_v120.php")
        self.registry=copy.deepcopy(REGISTRY)
        for row in self.registry["routes"]:
            target=self.root/row["script"];target.parent.mkdir(parents=True,exist_ok=True);target.touch()
        shutil.copyfile(GENERATOR.parents[1]/".htaccess",self.root/".htaccess")
        self.target=self.root/"public/.htaccess"
        self.target.write_text(ACTUAL)
    def invoke(self,*args):
        (self.root/"config/app_clean_routes_v119.json").write_text(json.dumps(self.registry))
        return subprocess.run([shutil.which("php"),str(self.root/"scripts/build_public_routes_v120.php"),*args],capture_output=True,text=True,timeout=10)
    def test_current_generator_parity_and_no_write_check(self):
        result=self.invoke("--check")
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertEqual(self.target.read_text(),ACTUAL)
        root_file=self.root/".htaccess"
        root_file.write_text("drift")
        self.assertNotEqual(self.invoke("--check").returncode,0)
        self.assertEqual(root_file.read_text(),"drift")
        self.assertEqual(self.invoke().returncode,0)
        self.assertEqual(root_file.read_text(),(GENERATOR.parents[1]/".htaccess").read_text())
        self.target.write_text("drift")
        self.assertNotEqual(self.invoke("--check").returncode,0)
        self.assertEqual(self.target.read_text(),"drift")
        self.assertEqual(self.invoke().returncode,0)
        self.assertEqual(self.target.read_text(),ACTUAL)
    def test_no_other_xml_or_wrong_target_or_zone(self):
        for change in [{"path":"/secret.xml"},{"script":"public/router.php"},{"zone":"operations"}]:
            self.registry=copy.deepcopy(REGISTRY)
            row=next(r for r in self.registry["routes"] if r["path"]==ROUTE["path"])
            row.update(change)
            (self.root/row["script"]).touch()
            with self.subTest(change=change):
                self.assertNotEqual(self.invoke().returncode,0)
                self.assertEqual(self.target.read_text(),ACTUAL)


if __name__=="__main__": unittest.main()
