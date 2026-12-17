-- Town or city used for report grouping. Existing locations may be street addresses.
ALTER TABLE offices ADD COLUMN main_location VARCHAR(100) NULL AFTER name;
