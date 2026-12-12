import { NextResponse } from 'next/server';
import { getContainer } from '@/infrastructure/container';

export const dynamic = 'force-dynamic';

/** Para el monitoreo del hosting: confirma que la app responde y que la base de datos contesta. */
export async function GET() {
  try {
    const { checkDatabase } = await getContainer();
    await checkDatabase();
    return NextResponse.json({ status: 'ok' });
  } catch {
    return NextResponse.json({ status: 'degraded' }, { status: 503 });
  }
}
