// SOURCE EXCERPT, NOT A STANDALONE SERVER. Original path: src/api.mjs
// Depends on createApi scope, access checks, managedJob, requireAdmin and json.
// Original source line 160
      if(path==='/api/payments/quickpay/callback'&&req.method==='POST'){try{return json(await payments.callback('quickpay',await req.text(),req.headers,url.origin));}catch(error){console.warn('Quickpay callback rejected: '+error.message);return json({error:'Quickpay callback verification failed'},400);}}

// Original source line 269
      if(path==='/api/payments/checkout'&&req.method==='POST'){const job=await managedJob();return json(await payments.checkout(job,url.origin,{test:job.order?.test===true,jobCollection:'jobs',returnPath:'/post',language:job.language||'fo'}));}

// Original source line 271
      if(path==='/api/payments/cancel'&&req.method==='POST'){const job=await managedJob();return json(await payments.cancel(job.id,url.origin));}

// Original source line 273
      if(path==='/api/payments/status'&&req.method==='POST'){const job=await managedJob();return json(await payments.refresh(job.id,url.origin));}

// Original source line 275
      if(path==='/api/admin/payments'&&req.method==='PUT'){requireAdmin();return json(await payments.configure(await body()));}

// Original source line 277
      if(path==='/api/admin/payments/quickpay/settings'&&req.method==='PUT'){requireAdmin();if(!paymentOptions.quickpayVault)throw new Error('Secure Quickpay settings storage is not configured');await paymentOptions.quickpayVault.save(await body());await audit('quickpay-credentials-updated','quickpay');return json({ok:true});}

// Original source line 279
      if(path==='/api/admin/payments/connection'&&req.method==='POST'){requireAdmin();return json(await payments.connection((await body()).provider));}

// Original source line 281
      if(path==='/api/admin/payments/invoice'&&req.method==='POST'){requireAdmin();const b=await body();return json(await payments.invoice(b.id,url.origin,b));}

// Original source line 283
      if(path==='/api/admin/payments/refresh'&&req.method==='POST'){requireAdmin();return json(await payments.refresh((await body()).id,url.origin));}

// Original source line 285
      if(path==='/api/admin/payments/refund'&&req.method==='POST'){requireAdmin();return json(await payments.refund((await body()).attemptId,url.origin));}

