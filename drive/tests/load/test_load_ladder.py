#!/usr/bin/env python3
import importlib.util
import pathlib
import threading
import unittest
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

spec=importlib.util.spec_from_file_location("ladder", pathlib.Path(__file__).with_name("load_ladder.py"))
ladder=importlib.util.module_from_spec(spec)
spec.loader.exec_module(ladder)

class Handler(BaseHTTPRequestHandler):
    mode="ok"
    def log_message(self,*args): pass
    def do_GET(self):
        if self.path!=ladder.PATH or self.mode=="fail":
            self.send_error(503)
            return
        self.send_response(200)
        if self.mode!="unmarked":
            self.send_header("X-ArcadeCloud-Load-Fixture","isolated-v1")
        self.end_headers()
        self.wfile.write(b"fixture")

class Server(ThreadingHTTPServer):
    request_queue_size=128

class Tests(unittest.TestCase):
    def setUp(self):
        Handler.mode="ok"
        self.server=Server(("127.0.0.1",0),Handler)
        self.thread=threading.Thread(target=self.server.serve_forever,daemon=True)
        self.thread.start()
    def tearDown(self):
        self.server.shutdown()
        self.server.server_close()
        self.thread.join()
    def test_ladder(self):
        report=ladder.run(self.server.server_port,levels=(5,10),seconds=2)
        self.assertTrue(report["passed"])
        self.assertFalse(report["capacity_certified"])
        self.assertEqual([s["virtual_users"] for s in report["stages"]],[5,10])
    def test_reject_unmarked(self):
        Handler.mode="unmarked"
        with self.assertRaises(RuntimeError):
            ladder.run(self.server.server_port,levels=(5,),seconds=2)
    def test_reject_failure(self):
        Handler.mode="fail"
        with self.assertRaises(RuntimeError):
            ladder.run(self.server.server_port,levels=(5,),seconds=2)
    def test_bounds(self):
        with self.assertRaises(ValueError):
            ladder.run(80)
        with self.assertRaises(ValueError):
            ladder.run(self.server.server_port,levels=(1000,))
    def test_percentile(self):
        self.assertEqual(ladder.percentile([1,2,3,4,100],.95),100)

if __name__=="__main__":
    unittest.main()
