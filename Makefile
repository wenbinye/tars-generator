### Makefile --- 

## Author: wenbinye@WenbindeMBP
## Version: $Id: Makefile,v 0.0 2021/01/10 14:20:33 wenbinye Exp $
## Keywords: 
## X-URL: 

# ANTLR 工具版本必须与 antlr/antlr4-php-runtime 匹配（0.10.0 -> 4.13.2）
ANTLR ?= antlr4
ANTLR_VERSION := 4.13.2

gen:
	@$(ANTLR) 2>&1 | head -1 | grep -q "Version $(ANTLR_VERSION)" || { echo "ANTLR version must be $(ANTLR_VERSION)"; exit 1; }
	cd src/parse && $(ANTLR) -Dlanguage=PHP -package tars\\parse Tars.g4
	./vendor/bin/php-cs-fixer fix src/parse --config=.php-cs-fixer.dist.php

.PHONY: gen
