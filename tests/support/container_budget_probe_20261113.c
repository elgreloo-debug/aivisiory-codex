/* Test-only static kernel probe; not a product/runtime dependency. */
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <unistd.h>
#include <time.h>
#include <sys/wait.h>
#include <sys/stat.h>
static void field(const char *path){char buffer[4096];FILE*f=fopen(path,"r");if(!f){printf("unavailable");return;}size_t n=fread(buffer,1,sizeof(buffer)-1,f);fclose(f);buffer[n]=0;while(n&&buffer[n-1]=='\n')buffer[--n]=0;for(size_t i=0;i<n;i++)putchar(buffer[i]=='\n'?' ':buffer[i]);}
static double now(void){struct timespec t;clock_gettime(CLOCK_MONOTONIC,&t);return t.tv_sec+t.tv_nsec/1e9;}
int main(int argc,char **argv){
 if(argc!=2)return 2;
 if(!strcmp(argv[1],"disk")){FILE*outside=fopen("/budget-outside","w");int denied=outside==NULL;if(outside)fclose(outside);FILE*f=fopen("/tmp/fill","w");if(!f)return 3;char*block=calloc(1,1048576);size_t bytes=0;for(int i=0;i<32;i++){size_t n=fwrite(block,1,1048576,f);bytes+=n;if(n<1048576)break;}fflush(f);struct stat st;if(fstat(fileno(f),&st)==0)bytes=(size_t)st.st_size;fclose(f);free(block);printf("{\"outside_denied\":%s,\"tmp_bytes\":%zu,\"memory_max\":\"",denied?"true":"false",bytes);field("/sys/fs/cgroup/memory.max");printf("\",\"cpu_max\":\"");field("/sys/fs/cgroup/cpu.max");printf("\",\"pids_max\":\"");field("/sys/fs/cgroup/pids.max");printf("\"}");return 0;}
 if(!strcmp(argv[1],"cpu")){for(int i=0;i<2;i++){pid_t p=fork();if(p<0)return 4;if(p==0){double end=now()+2;while(now()<end){}return 0;}}while(wait(NULL)>0){}printf("{\"cpu_stat\":\"");field("/sys/fs/cgroup/cpu.stat");printf("\"}");return 0;}
 if(!strcmp(argv[1],"memory")){size_t size=768ULL*1024*1024;volatile unsigned char*p=malloc(size);if(!p)return 5;for(size_t i=0;i<size;i+=4096)p[i]=1;printf("%d",p[0]);free((void*)p);return 0;}
 return 2;
}
