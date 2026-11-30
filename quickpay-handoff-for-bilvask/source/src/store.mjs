import { DatabaseSync } from 'node:sqlite';
import { mkdirSync } from 'node:fs';
import { dirname } from 'node:path';
export class LocalStore {
  constructor(path) { if (path !== ':memory:') mkdirSync(dirname(path), { recursive: true }); this.db = new DatabaseSync(path); this.db.exec('PRAGMA journal_mode=WAL; CREATE TABLE IF NOT EXISTS documents (collection TEXT NOT NULL, id TEXT NOT NULL, body TEXT NOT NULL, PRIMARY KEY(collection,id));'); }
  async get(collection, id) { const r = this.db.prepare('SELECT body FROM documents WHERE collection=? AND id=?').get(collection,id); return r ? JSON.parse(r.body) : null; }
  async list(collection) { return this.db.prepare('SELECT body FROM documents WHERE collection=?').all(collection).map(r => JSON.parse(r.body)); }
  async entries(collection) { return this.db.prepare('SELECT id,body FROM documents WHERE collection=?').all(collection).map(r => [r.id,JSON.parse(r.body)]); }
  async put(collection, id, body) { this.db.prepare('INSERT INTO documents(collection,id,body) VALUES(?,?,?) ON CONFLICT(collection,id) DO UPDATE SET body=excluded.body').run(collection,id,JSON.stringify(body)); return body; }
  async insertIfMissing(collection,id,body){return this.db.prepare('INSERT OR IGNORE INTO documents(collection,id,body) VALUES(?,?,?)').run(collection,id,JSON.stringify(body)).changes===1;}
  async compareAndSwap(collection,id,expected,value){return this.db.prepare('UPDATE documents SET body=? WHERE collection=? AND id=? AND body=?').run(JSON.stringify(value),collection,id,JSON.stringify(expected)).changes===1;}
  async sqlAll(sql,args=[]){return this.db.prepare(sql).all(...args);}
  async remove(collection,id) { this.db.prepare('DELETE FROM documents WHERE collection=? AND id=?').run(collection,id); }
  async batch(rows) { this.db.exec('BEGIN IMMEDIATE');try { const stmt=this.db.prepare('INSERT INTO documents(collection,id,body) VALUES(?,?,?) ON CONFLICT(collection,id) DO UPDATE SET body=excluded.body');for(const [collection,id,body]of rows)stmt.run(collection,id,JSON.stringify(body));this.db.exec('COMMIT'); } catch(error){this.db.exec('ROLLBACK');throw error;} }
  close() { this.db.close(); }
}
