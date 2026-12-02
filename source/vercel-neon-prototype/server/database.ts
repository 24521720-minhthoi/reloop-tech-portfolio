import {neon} from "@neondatabase/serverless";
import {schema} from "@/db/schema";

type Row=Record<string,unknown>;
type Query={sql:string;values:unknown[]};
type Result={results:Row[];meta:{changes:number}};
type Driver={run:(query:Query)=>Promise<Result>;batch:(queries:Query[])=>Promise<Result[]>};
function postgres(query:Query){let index=0;const sql=query.sql.replace(/\?/g,()=>`$${++index}`);if(index!==query.values.length)throw new Error("Invalid query parameters");return {sql,values:query.values};}

async function connect():Promise<Driver>{
  const connection=process.env.DATABASE_URL||process.env.POSTGRES_URL;
  if(connection){
    const sql=neon(connection,{fullResults:true,fetchOptions:{cache:"no-store"}});
    return {
      async run(query){const q=postgres(query);const r=await sql.query(q.sql,q.values,{fetchOptions:{signal:AbortSignal.timeout(20000)}});return {results:r.rows,meta:{changes:r.rowCount??0}};},
      async batch(queries){if(!queries.length)return [];const results=await sql.transaction(queries.map(query=>{const q=postgres(query);return sql.query(q.sql,q.values);}),{fetchOptions:{signal:AbortSignal.timeout(25000)}});return results.map(r=>({results:r.rows,meta:{changes:r.rowCount??0}}));}
    };
  }
  if(process.env.VERCEL||process.env.RELOOP_LOCAL_DB!=="1")throw new Error("DATABASE_URL must be configured for durable storage");
  const {PGlite}=await import("@electric-sql/pglite");
  const {mkdir}=await import("node:fs/promises");
  const {resolve}=await import("node:path");
  const folder=resolve(".data/reloop");await mkdir(folder,{recursive:true});
  const local=await PGlite.create(folder);
  return {
    async run(query){const q=postgres(query);const r=await local.query<Row>(q.sql,q.values);return {results:r.rows,meta:{changes:r.affectedRows??0}};},
    async batch(queries){if(!queries.length)return [];return local.transaction(async tx=>{const result:Result[]=[];for(const query of queries){const q=postgres(query);const r=await tx.query<Row>(q.sql,q.values);result.push({results:r.rows,meta:{changes:r.affectedRows??0}});}return result;});}
  };
}

class Statement {
  constructor(private database:Database,readonly sql:string,readonly values:unknown[]=[]){ }
  bind(...values:unknown[]){return new Statement(this.database,this.sql,values);}
  async run(){return this.database.run(this);}
  async all<T=Row>():Promise<{results:T[];meta:{changes:number}}>{return await this.run() as {results:T[];meta:{changes:number}};}
  async first<T=Row>():Promise<T|null>{return (await this.all<T>()).results[0]??null;}
}
class Database {
  private ready?:Promise<Driver>;
  private driver(){
    if(!this.ready)this.ready=connect().then(async driver=>{
      await driver.batch([{sql:"SELECT pg_advisory_xact_lock(1476123115)",values:[]},...schema.map(sql=>({sql,values:[]}))]);
      return driver;
    }).catch(error=>{this.ready=undefined;throw error;});
    return this.ready;
  }
  prepare(sql:string){return new Statement(this,sql);}
  async run(query:Query){return (await this.driver()).run(query);}
  async batch(queries:Query[]){return (await this.driver()).batch(queries);}
}
const registry=globalThis as typeof globalThis&{reloopPostgres?:Database};
export const database=registry.reloopPostgres??=new Database();
