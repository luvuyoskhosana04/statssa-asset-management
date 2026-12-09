import {DatabaseSync} from 'node:sqlite';
import {readFileSync} from 'node:fs';
export function database(path=':memory:') {
  const db=new DatabaseSync(path);
  db.exec(readFileSync(new URL('../drizzle/0000_demo_workspaces.sql',import.meta.url),'utf8').replace(/--> statement-breakpoint/g,''));
  return {
    prepare(sql) {
      const stmt=db.prepare(sql);
      return {
        bind(...args) {
          return {
            async first() { return stmt.get(...args)||null; },
            async run() { const result=stmt.run(...args); return {meta:{changes:Number(result.changes)}}; }
          };
        }
      };
    },
    close() {db.close();}
  };
}
