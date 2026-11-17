-- Synthetic snapshots only. Loaded exclusively by the disposable pilot.
CREATE FUNCTION public.nabeeh_pilot_catalog() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
BEGIN
  INSERT INTO public.nabeeh_catalog_products
    (tenant_id, connection_id, sku, name, price_halalas, stock, source_version, source_observed_at)
  SELECT NEW.tenant_id, NEW.id, fixture.sku, fixture.name, fixture.price, fixture.stock, 1,
         clock_timestamp() - fixture.age
  FROM (VALUES
    ('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'::uuid, 'store-rose', 'featured-01', 'باقة ورد', 15950, 4, interval '0'),
    ('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'::uuid, 'store-rose', 'rose-white', 'باقة بيضاء', 12900, 3, interval '0'),
    ('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'::uuid, 'store-cake', 'featured-01', 'كيكة الفانيلا', 9900, 0, interval '0'),
    ('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'::uuid, 'store-rose', 'stale-01', 'باقة قديمة', 3900, 2, interval '1 hour'),
    ('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'::uuid, 'store-cake', 'stale-01', 'كيكة قديمة', 2900, 2, interval '1 hour')
  ) AS fixture(tenant_id, store_id, sku, name, price, stock, age)
  WHERE fixture.tenant_id = NEW.tenant_id AND fixture.store_id = NEW.external_store_id;
  RETURN NEW;
END;
$$;
CREATE TRIGGER nabeeh_pilot_catalog AFTER INSERT ON public.nabeeh_connector_installations
FOR EACH ROW EXECUTE FUNCTION public.nabeeh_pilot_catalog();
REVOKE ALL ON FUNCTION public.nabeeh_pilot_catalog() FROM PUBLIC;
