const upsert='INSERT INTO documents(collection,id,body) VALUES(?,?,?) ON CONFLICT(collection,id) DO UPDATE SET body=excluded.body';
export class CloudflareStore {
  constructor(db){this.db=db;}
  async get(collection,id){const row=await this.db.prepare('SELECT body FROM documents WHERE collection=? AND id=?').bind(collection,id).first();return row?JSON.parse(row.body):null;}
  async list(collection){const {results}=await this.db.prepare('SELECT body FROM documents WHERE collection=?').bind(collection).all();return results.map(row=>JSON.parse(row.body));}
  async entries(collection){const {results}=await this.db.prepare('SELECT id,body FROM documents WHERE collection=?').bind(collection).all();return results.map(row=>[row.id,JSON.parse(row.body)]);}
  async put(collection,id,body){await this.db.prepare(upsert).bind(collection,id,JSON.stringify(body)).run();return body;}
  async insertIfMissing(collection,id,body){const result=await this.db.prepare('INSERT OR IGNORE INTO documents(collection,id,body) VALUES(?,?,?)').bind(collection,id,JSON.stringify(body)).run();return result.meta.changes===1;}
  async compareAndSwap(collection,id,expected,value){const result=await this.db.prepare('UPDATE documents SET body=? WHERE collection=? AND id=? AND body=?').bind(JSON.stringify(value),collection,id,JSON.stringify(expected)).run();return result.meta.changes===1;}
  async sqlAll(sql,args=[]){return (await this.db.prepare(sql).bind(...args).all()).results;}
  async remove(collection,id){await this.db.prepare('DELETE FROM documents WHERE collection=? AND id=?').bind(collection,id).run();}
  async batch(rows){await this.db.batch(rows.map(([collection,id,body])=>this.db.prepare(upsert).bind(collection,id,JSON.stringify(body))));}
}
